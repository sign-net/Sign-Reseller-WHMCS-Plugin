# Contributing to Sign.net Reseller for WHMCS

Thank you for helping. This guide covers setting up, the checks every change must pass, the rules the
code follows, and how to send a change.

The plugin has two parts: a provisioning module (one WHMCS service is one Sign.net private-label
portal) and an addon (packages, add-ons, allowance and a list of what needs attention). It calls
Sign.net's reseller console API, `/console/{slug}/reseller/*`, with an access token minted from the
reseller's API key. The user-facing docs are [README.md](README.md) and [docs/INSTALL.md](docs/INSTALL.md);
[docs/TESTING.md](docs/TESTING.md) is the manual test run in a real WHMCS.

## This repository is public

Issues, pull requests, commits and code are visible to everyone. Never put any of these in them:

- an API key, access token, password, or a dump of WHMCS's `$params`;
- a customer's name, email address or portal address;
- details of Sign.net's systems beyond what this repository's own docs say.

The module log masks keys and tokens, but read an excerpt before you paste it. To report a
vulnerability, follow [SECURITY.md](SECURITY.md) instead of opening an issue.

## Setting up

You need PHP 8.1 or later, Composer 2, and the `pdo_sqlite` extension for the tests.

```bash
composer install
```

Composer installs development tools only: the plugin itself runs without it. To try the plugin in a
real WHMCS, follow [docs/INSTALL.md](docs/INSTALL.md).

## Checks

Every change must pass these. CI runs them on PHP 8.1 to 8.4:

```bash
vendor/bin/phpunit
vendor/bin/phpstan analyse --memory-limit=1G   # level 8 + strict rules, no baseline
vendor/bin/phpcs                               # PSR-12; warnings (120-column lines) fail too
find modules tests -name '*.php' -print0 | xargs -0 -n1 php -l
composer validate --strict
```

CI also checks that the API client never references WHMCS, and that no real Sign.net API key is
committed, in the files or in any commit a change adds.

## Layout

| Path | What lives there |
|---|---|
| `modules/servers/signnet/signnet.php` | The `signnet_*` functions WHMCS calls. Thin: each hands over to `Module\ServerModule`. |
| `modules/addons/signnet_reseller/` | The addon's `signnet_reseller_*` functions and `hooks.php`. Thin too. WHMCS loads both on its pages, so they must load without the server module's folder, which holds their classes. |
| `modules/servers/signnet/lib/ResellerApi/` | `SignNet\ResellerApi`: the API client. **Never references WHMCS** (CI greps for it), because it is meant to become a standalone package. |
| `modules/servers/signnet/lib/Whmcs/` | `SignNet\Whmcs`: `Db/` (the plugin's tables and WHMCS's `tblhosting`), `Support/` (settings, logging, error text, HTML), `Provisioning/` (create, plan, lifecycle), `Module/` (what the entry functions do), `Usage/` (what portals used, and what counts as extra), `People/` and `Branding/` (a portal's people, colours and logos), `Import/` (a service for a portal that has none), `Customer/` (the customer's own pages), `Admin/`, `Catalogue/` and `Hooks/` (the addon). |
| `modules/servers/signnet/templates/` | Client-area Smarty templates. |
| `modules/servers/signnet/texts.php` | What customers read, in English, as lines a reseller can copy into WHMCS's override files. |
| `tests/` | PHPUnit. `tests/stubs/` fakes WHMCS; `tests/Support/` holds the base test cases and canned Sign.net answers. |

## Rules

- **PHP 8.1 is the floor** (WHMCS 8.13), and the code must also run on WHMCS 9.0 and 9.1, up to PHP 8.4: no
  readonly classes, `true`/DNF types or typed class constants, and nothing PHP 8.4 deprecates. PHPStan enforces
  `phpVersion: 80100`, and a deprecation fails the tests.
- **No callable written as `name(...)`.** PHP 8.1, 8.2 before 8.2.19 and 8.3 before 8.3.7 can crash when an
  exception passes through a call that was given one (php/php-src#14003). Write `[Quota::class, 'fromArray']`, or an
  arrow function for a private method; a test fails otherwise.
- **No Composer at runtime.** WHMCS ships its own vendor directory, so `lib/autoload.php` loads the
  plugin's classes. Dev tools only in `composer.json`.
- **Entry points never let an exception reach WHMCS.** Module functions answer `"success"` or a
  message for the administrator (`Support\ErrorText::describe()` for API failures).
- **Never log or show a secret.** Calls reach the module log only through `LoggingTransport`, which
  masks the key, tokens and confirmation keys. Never log `$params`: it holds `serverpassword`.
- **Creating a portal must stay idempotent.** `ProvisionService` records an attempt before calling
  Sign.net and, after a lost answer, looks for the portal before trying again. A hostname Sign.net
  says is taken is adopted only when this service's own unanswered attempt explains it. Keep both.
- **An import places a real order, and links last.** `Import\PortalImport` asks WHMCS for the order, without an
  invoice, an email or a run of Create, which does nothing if WHMCS runs it all the same. It looks up the service
  WHMCS made in `tblhosting` rather than trust WHMCS's answer, and sets its dates before the order is accepted and
  again after. Only the module's own "Link existing portal", run last, gives the service the portal, so whatever stops
  an import before that leaves the portal as it was.
- **No `signnet_ListAccounts`.** With it, WHMCS's *Sync Accounts* would match portals to clients by email address, and
  could create clients and end services. Who gets a portal is the administrator's explicit choice.
- **One command at a time on a service.** WHMCS runs the module from web requests, the cron and the
  module queue at once. A command that changes the service or its portal runs under
  `Provisioning\ServiceLock` and reads the service's link inside it. Never nest the lock: an approval
  lets go of it before the run it starts. Whatever runs without it (pages, "Refresh from Sign.net",
  "Retry domain attach", "Resend owner invite", "Check again", hooks) saves only what it learnt, with
  `ServiceRepository::saveChanges()`.
- **Reseller calls go through `ConsoleSender`**, which puts the reseller's slug (its primary host) in
  the path. A key learns the slug only from `GET /console/dashboard`, so it is learnt once per access
  token and stored with it, and a 403 `FORBIDDEN` learns it again once in case the host was renamed.
- **Orders spend Sign.net's rate limits.** Its billing routes allow 60 calls a minute per IP, its
  portal routes another 60, and allocations (new portals, assignments, add-ons) 20 a minute per
  reseller, shared by all its keys. A new portal's order reads only `billing/quota`, its package and
  the add-ons it orders (the list once per run, through `AddonCatalogue`), and trusts the package
  outcome in the provisioning answer rather than reading the assignment back. Every read added there
  lowers how many orders a minute WHMCS can take. Pages read a portal through `Module\PortalCache`,
  which remembers a failed read for a while too, so reloading a page while Sign.net cannot answer
  does not spend them.
- **Pages wait briefly for Sign.net.** Whatever a page shows is read with a page's `Patience`, which
  gives up within seconds and never asks twice for what was too slow. Only a command waits longer: one
  given up too soon may have been carried out all the same.
- **What portals used is read for all of them at once**, by `Usage\UsageReader`, about once an hour. Pages and
  WHMCS's usage billing read what it kept in the plugin's own table. Never read it portal by portal: that would
  spend the rate limits, and Sign.net counts one portal's month differently.
- **What a customer sees or can do is the reseller's choice**, product by product, and off until they choose. A
  client-area page or form answers only through `Customer\CustomerArea`, which checks the product's setting, who
  is signed in, the token and how often.
- **What a customer reads is in `texts.php`**, so that resellers can translate it. A template shows it as
  `{$signnet.text.<key without signnet_>|escape}`, and PHP asks `Support\Texts`: `Texts::forCustomer()` answers in the
  reseller's words, `new Texts()` in the plugin's own English, for administrators and for whatever is logged or stored.
  Write whole sentences, with `:name` where a value goes. Name a key in full, `'signnet_…'`, because a test looks for
  it. Never rename or remove a key or a template variable that was released, or give it another meaning: resellers'
  language files and copied templates use them. What WHMCS stores or translates itself is not there: metrics' names,
  the order form's fields and the welcome email.
- **ConfigOptions are positional.** WHMCS stores them as `configoption1..N`: only ever append, and read a blank
  one as the choice that changes nothing, which is what every product sold before has.
- **The plugin's tables are never dropped.** `Db\Schema::install()` is idempotent and only adds.
- **Read query rows through `Db\Rows`**; PHPStan rejects property access on the untyped objects the
  query builder returns.
- **Codes are not safe array keys.** PHP turns a numeric string key (`"100"`) into an int, and
  Sign.net codes may be numeric. Type code-keyed maps `array<array-key, int>` and read keys back
  with `(string)`, or prefix the key (`AddonCatalogue` does).
- **Escape all HTML output** with `Support\Html::escape()`. Only checkout errors use
  `Hooks\CustomerHtml`, because WHMCS has already encoded what customers type there; the plugin's
  own rows hold plain text. Text written into WHMCS's own tables for WHMCS to show, such as an
  add-on's configurable option, is encoded too: WHMCS keeps its text encoded and prints it as stored.
  Admin POSTs check `check_token('WHMCS.admin.default')`; client-area POSTs carry the CSRF token.
- **Keep it small and plain.** One responsibility per class, functions short enough to read without
  scrolling, names that say what a thing is for, no dead code, and comments only for a why the code
  cannot show.

## Tests

- Every change needs tests. Glue tests run against an in-memory SQLite database standing in for
  WHMCS's (`DatabaseTestCase`), with a fake Sign.net behind every client the plugin builds
  (`ModuleTestCase`, `SignNetResponses`, the SDK's `FakeTransport`). `WhmcsFake` records what the
  plugin told WHMCS (`logModuleCall`, `logActivity`, `localAPI`) and answers `localAPI`. SQLite has
  no named locks, so the plugin runs unlocked there; `MysqlLocks` gives a test MySQL's.
- `tests/bootstrap.php` defines the `WHMCS` constant, so tests can `require_once` entry files.
- Test keys use the key id `0123456789abcdef0123456789abcdef`. CI fails on a key with any other id.
- `docs/TESTING.md` quotes the plugin's screens and messages exactly. When one changes, update its case
  there too, or testers check against stale expectations.

## Commits and pull requests

- Branch from `main`, and open your pull request against `main`.
- One logical change per commit. A commit message is a summary in the imperative ("Add", not "Added"),
  then a **Why:** paragraph (the problem) and a **What:** paragraph (the change, not the file list).
- Say in the pull request how you checked the change. Try anything an administrator or a customer sees
  in a real WHMCS.
- Contributions are accepted under the project's [MIT licence](LICENSE).
