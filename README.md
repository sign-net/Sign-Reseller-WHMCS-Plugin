# Sign.net Reseller for WHMCS

[![CI](https://github.com/sign-net/Sign-Reseller-WHMCS-Plugin/actions/workflows/ci.yml/badge.svg)](https://github.com/sign-net/Sign-Reseller-WHMCS-Plugin/actions/workflows/ci.yml)
[![Latest release](https://img.shields.io/github/v/release/sign-net/Sign-Reseller-WHMCS-Plugin)](https://github.com/sign-net/Sign-Reseller-WHMCS-Plugin/releases/latest)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)
![PHP 8.1+](https://img.shields.io/badge/PHP-8.1%2B-777bb4.svg)
![WHMCS 8.13 | 9.0 | 9.1](https://img.shields.io/badge/WHMCS-8.13%20%7C%209.0%20%7C%209.1-0b6e4f.svg)

Sell Sign.net private-label signing portals from WHMCS. Each WHMCS service is one portal, on the
customer's own hostname, holding one of your Sign.net packages. WHMCS creates, suspends and
deletes it, and your customers see it on their service page.

It has two parts:

| Part | Folder | What it does |
|---|---|---|
| **Provisioning module** "Sign.net Private Label" | `modules/servers/signnet/` | Creates the portal when an order is paid, suspends and unsuspends it with the service, applies package and add-on changes, deletes it on termination, and shows it on the admin and client service pages. |
| **Addon** "Sign.net Reseller" | `modules/addons/signnet_reseller/` | Your Sign.net packages and add-ons (create, edit, archive, and turn them into WHMCS products and configurable options), your allowance and points, the people and branding of each portal, an import for the portals you already have, and a list of services that need attention. Also sets the default branding new portals start with. |

## Features

- **Hands-off provisioning.** A paid order creates the portal with its owner, package and add-ons, and
  Sign.net emails the owner a link to set a password.
- **Safe to retry.** A retried Create finishes what an earlier attempt started, and never makes a second
  portal, even when Sign.net's answer was lost.
- **Orders over your allowance wait for you.** Nothing is created in Sign.net until you approve one, unless
  the product is set to confirm automatically.
- **The portal follows the service.** Suspend and unsuspend, upgrades, downgrades and add-on changes, and
  deletion on termination.
- **Bring in the portals you already have.** Turn a portal from your Sign.net account into a service of the client
  you choose, billed from the day you choose. WHMCS sends them no invoice and no email for the import itself.
- **Your catalogue, managed in WHMCS.** Create, edit and archive Sign.net packages and add-ons, and turn
  them into WHMCS products and configurable options.
- **A client area that explains itself.** Customers see their portal's state, the DNS records to create,
  each with a Copy button, and what their package includes.
- **In your customers' language.** Translate what customers read from the plugin, or put it in your own words, in
  WHMCS's language overrides.
- **Usage, and charging for it.** See how much of its package each portal has used, show it to customers if you
  like, and have WHMCS bill them for what goes past it, at your own prices.
- **People and branding without leaving WHMCS.** Add, import and remove the people on a portal, email them a new
  set-password link, and change its colours and logos. You choose, product by product, whether customers can too.
- **A dashboard for you.** Your Sign.net plan, allowance and points, credit about to lapse, customers ready for a
  bigger package, and a list of services that need attention.
- **Secrets stay secret.** WHMCS stores the API key encrypted, and the module log masks keys and tokens.

## Installation

Download `signnet-whmcs-plugin-<version>.zip` from the
[latest release](https://github.com/sign-net/Sign-Reseller-WHMCS-Plugin/releases/latest), and copy the
`modules` folder inside it into your WHMCS root. Then follow **[docs/INSTALL.md](docs/INSTALL.md)** to
activate the addon, connect your Sign.net account and sell your first portal. It also covers day-to-day
use.

To test the plugin in a real WHMCS before you rely on it, follow **[docs/TESTING.md](docs/TESTING.md)**.
What changed in each version is in [CHANGELOG.md](CHANGELOG.md).

## Requirements

- WHMCS 8.13 (PHP 8.1 to 8.3), 9.0 (PHP 8.2 or 8.3) or 9.1 (PHP 8.2 to 8.4).
- MySQL 5.7.5 or later, or MariaDB 10.0.2 or later. Older ones cannot hold two locks at once, which the plugin
  needs to run a service's commands one at a time.
- PHP extensions `curl` and `json`. `intl` is optional; it converts internationalised portal
  addresses (`bücher.example`) to their `xn--` form.
- A Sign.net reseller account on a Sign.net plan, and an API key (`snk_live_…`) with the scopes
  `reseller:read`, `reseller:provision` and `reseller:packages`.

## How a service maps to a portal

| WHMCS | Sign.net |
|---|---|
| Order paid (auto-setup) or **Create** | Portal created on the "Portal address" custom field (or the domain), with its owner (the client), the product's package and the add-ons the customer chose. Sign.net emails the owner a link to set a password. |
| **Suspend** / **Unsuspend** | Portal suspended with WHMCS's reason (you and Sign.net see it; the portal's own people never do), or unsuspended. A suspension Sign.net made can only be lifted by Sign.net. One made in your Sign.net console stays until you lift it there, or run Unsuspend on the service's page: WHMCS's automatic unsuspension after a client pays leaves it. |
| **Change Package** (upgrade, downgrade, configurable options) | Package swapped and add-on quantities changed to match, at once. Sign.net bills you for the most the portal held in your plan's cycle: see [Plan changes](docs/INSTALL.md#plan-changes). |
| **Terminate**, also run by **Cancel Order**, **Cancel & Refund** and **Set as Fraud** on an order | Portal deleted, when the product lets it: by default only after the client asked to cancel, whoever runs Terminate. **Allow deletion** on the service page lets one Terminate through. Deleting cannot be undone, and a hostname whose domain was connected can never be used again. |
| The product's **usage metrics**, once the product counts extra use, and you turn them on and price them | What the portal used past its package: documents and notarisations by the month, seats and templates as they stand. See [Charge for extra use](docs/INSTALL.md#7-charge-for-extra-use-optional). |

Creating is safe to repeat: a retried Create finishes what an earlier attempt started, and never
makes a second portal. An order that would take you past your Sign.net allowance waits for your
approval, and nothing is created in Sign.net until then.

## Known limitations

The plugin comes in English. You can [translate what your customers
read](docs/INSTALL.md#8-your-customers-language-optional), but not the names of packages, add-ons and usage metrics, nor
what you see yourself in the admin area. The other limits come from Sign.net's current API:

- A hostname can be used by one portal only, whichever reseller sold it. Deleting a portal frees its
  hostname only if the domain was never connected; otherwise nobody can use it again. Checkout can
  only check the hostnames your own WHMCS knows about, so Sign.net may still refuse one after the
  order is paid.
- A portal's address must be on a domain of the customer's own: Sign.net gives none under its own domain,
  and checkout refuses one.
- Some things can be done only on the portal itself, by its owner or an administrator, on its Organisation page:
  handing the portal to a new owner (only its owner can), taking away an administrator's access, and choosing which
  address its emails are sent from. A portal's name and address cannot be changed from WHMCS once it is made.
- Sign.net limits how many live portals a reseller account can have. An order past the limit fails, and
  says so; Sign.net can raise it for you.
- Your Sign.net bill counts the most a portal held at any one time in your plan's cycle, so a downgrade, a
  smaller add-on quantity or a deleted portal lowers it only from the next cycle. Do not offer downgrades,
  or credit for them, on these products: [Plan changes](docs/INSTALL.md#plan-changes) says how.
- Swapping a portal's package is not atomic: for a moment it holds none, and the credit it carried
  is written off. The plugin first checks that the new package would fit your allowance, so a change
  that has to wait for your approval leaves the portal as it is. If Sign.net then refuses the new
  package all the same, the old one and its add-ons are put back, but the credit stays written off.
- Sign.net allows five token requests per fifteen minutes per IP address, whichever keys they are
  for. The plugin shares each key's token across every WHMCS process, and once Sign.net refuses a
  key it waits five minutes before asking about that key at that address again, Test Connection
  included. Two keys that Sign.net keeps refusing, or several WHMCS installations behind one IP
  address, can still use up the five. No key can then get a new token until the time Sign.net gives,
  and the plugin asks for none.
- Sign.net takes about 20 new portals a minute per reseller account, shared by all its API keys,
  and fewer when orders include add-ons, because each add-on is a write of its own. An order past
  that fails with "Sign.net is rate limiting these requests; try again in <n> seconds." Retry it
  from WHMCS's module queue: a retry never creates a second portal, and never deletes one its product
  protects.
- There is no sandbox. A key's prefix names the Sign.net deployment that minted it: `snk_live_` on
  production, `snk_test_` on any other, such as staging. A key works only there, and the portals it
  creates there are real.

## Development

```bash
composer install          # dev tools only; the plugin itself needs no Composer at runtime
vendor/bin/phpunit        # unit tests; WHMCS is faked with SQLite and recording stubs
vendor/bin/phpstan analyse --memory-limit=1G
vendor/bin/phpcs          # PSR-12
```

CI runs these and the rest of the checks in [CONTRIBUTING.md](CONTRIBUTING.md) on PHP 8.1 to 8.4.

| Path | Namespace | |
|---|---|---|
| `modules/servers/signnet/lib/ResellerApi/` | `SignNet\ResellerApi` | The Sign.net Reseller API client. Knows nothing about WHMCS, so it can become a standalone package. |
| `modules/servers/signnet/lib/Whmcs/` | `SignNet\Whmcs` | Everything WHMCS: the module, the addon pages, hooks and the plugin's tables. |
| `modules/servers/signnet/lib/autoload.php` | | Loads both, since WHMCS ships its own Composer vendor directory. |
| `tests/` | `SignNet\Tests` | PHPUnit tests, with WHMCS stubs in `tests/stubs/`. |

See [CONTRIBUTING.md](CONTRIBUTING.md) for the conventions this code follows and how to send a change.

## Security

Please report vulnerabilities privately, as [SECURITY.md](SECURITY.md) describes, never in a public issue.

## License

MIT: see [LICENSE](LICENSE).

WHMCS is a trademark of WHMCS Limited. This project is not affiliated with or endorsed by WHMCS Limited.
