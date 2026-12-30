# Changelog

Notable changes to the plugin, newest first. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions follow
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## Unreleased

### Added

- **Usage.** The service page shows how much of its package a portal has used. A product can show its customers
  too, with a *Running low* note and a link to WHMCS's upgrade page when little is left. Off until you turn it on.
- **Charging for extra use.** WHMCS's usage billing can bill customers for the documents, notarisations, seats and
  templates their portals use past the package, at your own prices. Nothing is counted for charging until you set
  the product to, and nobody is charged until you turn on a metric and price it.
- The dashboard shows your points pool and what is left of it, unused documents and notarisations that lapse within
  seven days, and the portals that may need a bigger package.
- **People on a portal.** The addon's new **Portals** tab lists your live portals, and its **People** page adds one
  person or a pasted list of up to 100, removes someone, and emails them a new link to set a password.
- A product can give its customers the same page in WHMCS, within the package's seats or beyond them. Off until you
  turn it on.
- **Colours and logos.** The Portals tab also changes a portal's logos and colours. A product can give its customers
  the same page. Off until you turn it on.
- **New portals' logos**, a new addon setting, starts each new portal with the logos of one you choose, instead of
  Sign.net's own.
- **Logo upload address**, another, is for an address Sign.net may give you to upload logos to. Left blank, logos
  go where Sign.net's API says.
- **Where new owners ask for help**, on the Portals tab, sets the support contact in the email that welcomes every
  new portal's owner.
- **Your customers' language.** You can translate what customers read from the plugin, on their service's page and at
  checkout, or put it in your own words, in WHMCS's override files (`lang/overrides`). No update touches those, and a
  text you leave out shows in English. The order form's **Portal address** and **Portal name** can be translated in
  WHMCS too.
- **Import existing portals**, also on the Portals tab, turns a portal you already have in Sign.net into a service of
  the client you choose, on the product and next due date you choose. It asks WHMCS for no invoice and no email to the
  client, and leaves the portal as it is, except that the client becomes the owner of a portal nobody is on. Your
  administrator role needs WHMCS's permission *Add New Order*. The dashboard and the activity log now suggest it for a
  portal whose WHMCS service was deleted.
- The plugin runs on WHMCS 9.1, and on PHP 8.4.
- **Allow deletion**, a new button on the service page, lets one **Terminate** within an hour delete a portal
  its product protects. The button deletes nothing itself.
- The dashboard lists more of what needs you:
  - a live portal whose WHMCS service is Completed, Cancelled, Terminated or Fraud, or still Pending, as one is after
    **Link existing portal** until you run **Create**. The service page says so too;
  - an Active or Suspended service whose portal holds no package in Sign.net, another package than its product
    sells, or one that only Sign.net can end;
  - an active portal made more than three days ago whose address has never been seen working;
  - a live portal whose service was moved to a product of another kind, such as web hosting, and has no buttons for it;
  - a portal whose package or add-ons could not be applied, with the reason and what to run next;
  - an order the plugin refused before asking Sign.net, such as one with no portal address or on a server without
    a usable API key.
- WHMCS's cron looks for a new portal's DNS, so the portal shows as live once its records are in place, without
  anyone opening its service.
- When Sign.net makes a portal but cannot email its owner the link to set a password, Create still succeeds, the
  activity log says so, and the service page and the dashboard list it until **Resend owner invite** succeeds.
- The service page points out a portal whose owner is not the service's client, for example after a service
  changes hands.
- Checkout refuses a portal address under Sign.net's own domain, which Sign.net never gives, and an order
  without the customer's first and last name, which Sign.net needs for the portal's owner. Both used to fail
  once the order was paid.
- When an order or a change of plan is confirmed past your allowance, by your approval or because the
  product confirms automatically, the activity log says by how much. A held order says how Sign.net bills what
  goes past the allowance.
- The package and add-on forms say what the quantities mean. Documents and notarisations are given for each
  cycle of your own Sign.net plan, and the forms warn you when a package or add-on is billed on another cycle.
- A package's edit page says how many portals hold it, and that new quantities only reach portals given the
  package afterwards.
- The page that makes a WHMCS product from a package, and the installation guide, say to offer only larger packages
  as upgrades: WHMCS credits a customer who moves to a smaller one, but Sign.net bills you for the most their portal
  held in your plan's cycle.
- The Packages and Add-ons pages name the products that still sell an archived package or offer an archived
  add-on. The Add-ons page also points out options that have no maximum, that WHMCS charges wrongly on a
  product, or that have no price in one of your currencies.
- After you create a product or a configurable option, the addon names the WHMCS currencies it has no price in.
- When the client area cannot show a customer's portal, the activity log says why, at most once an hour for each
  service, in an entry starting `Sign.net: the client area could not show the portal of service #<id>:`.
- The installation guide says how to remove the plugin, what cancelling an order does to its portal, and what to
  do when a service changes hands.

### Changed

- A product's *Automated termination* setting now holds for every **Terminate**, whoever runs it. Retrying
  refused terminations from WHMCS's module queue used to delete the very portals the setting protects.
- **Terminate** looks for the portal of a provisioning call Sign.net never answered. It used to send you to
  **Create**, which could make a portal for an order the client had just given up.
- Commands on one service run one after the other. One that finds another still running after five seconds
  changes nothing and says so.
- **Link existing portal** names the linked portal's owner in the activity log, so you can check that it is the
  client's, and the service that had the portal before, if one did. It takes the portal's tenant id out of any other
  service's Username, so usage billing counts the portal for one service only.
- **Unlink (keeps the portal)** names the portal's tenant id in the activity log, and empties the service's
  Username, so the service can be linked to another portal by the address in its Domain.
- Sign.net now frees the address of a deleted portal whose domain was never connected, so the plugin no longer
  refuses such an address. It also lets go of the address of an order that was cancelled before it got a portal.
- A change of package or add-ons is checked as a whole before anything changes. One that would go past your
  allowance is held, and the portal keeps its package, its add-ons and the credit it carries.
- An approval covers no more than the figures it was given for. An order or a change that would go further past
  your allowance by then is held again.
- An order is held when its portal's owner would take one seat more than your allowance has left. The owner takes a
  seat before the package arrives, so such an order used to go past the allowance without a word.
- An order that cannot be sold, because its package or an add-on is archived or your reseller account is on no
  plan, now stops before the portal is made on products that confirm automatically too.
- An archived package can no longer be made into a WHMCS product or linked to one. The page says to activate it
  first.
- **Link product** offers only products with no module or already on the Sign.net module, and refuses any other.
  It used to replace another module and its settings at once.
- A configurable option's maximum quantity must now be 1 or more, because WHMCS reads 0 as no limit. To stop
  selling an add-on, untick every product it is offered on or, if customers already have it, hide the option in its
  option group, which keeps it for them.
- An add-on whose code holds anything but the letters A to Z, digits, hyphens and underscores can no longer be
  made into a configurable option, and the page says why. Options that already exist keep working.
- The package and add-on forms refuse what Sign.net would not keep: more than 10,000,000 of an item, a name over
  255 characters or a description over 1,024.
- The addon no longer offers the nine portal feature settings, which Sign.net has withdrawn. A choice saved
  earlier is ignored: new portals have every feature, and portals you already have stay as they are.
- The support and website URL settings say what a new portal does without them.
- The dashboard's allowance table says for each item whether Sign.net bills what goes past the allowance, and in
  what bundles. It shows **None left** and **Not in your plan**, says which dates its Used column counts, and
  explains why deleting a portal lowers your Sign.net bill only from the next cycle, or not at all if your plan
  is billed once.
- The service page names what a portal is allocated in words. It says that the people of a portal without a
  package cannot make templates, and that what else they use comes straight from your allowance.
- The *Sign.net Portal Welcome* email no longer names Sign.net, which your customers may not know. It says when
  the owner's link opens, that it works for 24 hours, and that the owner can ask for a new password on the portal's
  sign-in page. An email already installed is not changed, because you may have edited it: INSTALL's Upgrading
  section gives the new wording.
- A customer's service page no longer shows the portal's tenant id as a username, or the name of Sign.net's API
  server.
- A page no longer waits a minute and a half for a Sign.net that does not answer. The client area and the
  addon's pages give up after ten seconds for each thing they show, the service page and **Check again** after
  25, and then show what WHMCS knows. **Test Connection** answers within seconds too.
- While Sign.net is rate limiting, failing or out of reach, the service page and the client area wait before
  asking about a portal again: a minute, or as long as Sign.net asks, up to an hour. **Refresh from Sign.net**
  and the other commands still ask at once.
- The page that opens after a command on a service shows what the command just read instead of asking Sign.net
  again, unless the command may have changed the portal.
- More of Sign.net's refusals are explained in words that say what to do next. For any other, the message adds
  Sign.net's own sentence, which for an invalid request names the field at fault.
- The module writes a portal's tenant id and address to its WHMCS service only when they are in the form
  Sign.net issues them. Otherwise the command says so and leaves the service's Username and Domain as they were.
- Upgrading adds a table, `mod_signnet_usage`, ten columns to the plugin's service table and one to its token
  table, and records the WHMCS order of each existing link's service. WHMCS's database user needs the `ALTER`,
  `CREATE` and `INDEX` privileges for it.

### Fixed

**Orders and changes of plan**

- An order or a change of plan that fits your allowance exactly is no longer held. What a portal's people
  already use was counted against it twice, so your last seats could not be sold, and neither could a swap for a
  package of the same size.
- When your allowance moves while an order is being confirmed past it, the plugin confirms once more with the
  new figures instead of holding the order or leaving the portal without its package.
- An over-allowance approval covers only the run it starts. A run that failed or was held again used to keep it,
  and a later change of plan, such as an upgrade the customer paid for, was then confirmed past the allowance
  without a new approval.
- When Sign.net limits how often packages can be assigned, a change of plan waits up to a minute and goes on,
  instead of leaving the portal without its package.
- When Sign.net's answer to part of a change of plan is lost, the plugin reads what the portal holds and finishes
  the change.
- A portal keeps an add-on at its old quantity when Sign.net refuses the new one, or while the new one waits for
  your approval. The message about any change that fails says how the portal was left.
- A portal that holds an add-on you have since archived can have its other add-ons changed.
- A package or add-on the portal was already given in the Sign.net console is explained, and running the action
  again settles it.
- An order past Sign.net's limit on live portals says so, instead of showing a code.
- An add-on's configurable option is offered only on products WHMCS bills the same way: a one-time add-on on
  one-time products, any other on recurring ones. On the wrong kind it was charged every month, for one month
  only, or not at all.
- An archived add-on can no longer be made into a configurable option.
- A product whose package was archived keeps it in its Module Settings, marked "(archived)". Before, the list
  left the package out, so saving the product for another reason could give it a different one.
- An order field with a display name, such as `Portal address|Your portal's address`, is recognised at checkout,
  and linking a product no longer adds a second one.
- An order no longer fails because a configurable option's name is only digits, or because there is a space before the
  `|` in an order field's name.
- A WHMCS product add-on given the Sign.net module by mistake no longer touches the portal of the service it
  belongs to. Its commands say why they do nothing.

**Lost answers and reused services**

- 1.1.0's notes said that after a lost answer a portal is adopted only when Sign.net says its hostname is taken,
  which was not what the plugin did. A portal is now adopted only when it fits the lost call: it is on the
  address the call asked for, it was created after the call was sent, and it is owned by the email address the
  call gave, even if the client's has changed since. A portal with no owner yet is adopted only on a later run
  than the call's, and no portal is adopted while another service has a call in doubt for the same address. Any
  other portal on that address is reported as already in use.
- When getting an access token or the reseller's console address fails before a portal is requested, the attempt
  is recorded as failed, not in doubt, so the next Create requests the portal instead of looking for one.
- When something in front of Sign.net gives up on a provisioning call, with an error page of its own, the call is
  in doubt, as after a time-out. The message used to say that no portal was made, though Sign.net could still be
  making it, and the next Create then reported its address as already in use.
- A second **Create** that Sign.net refuses, or that never reaches it, no longer settles an order whose first call may
  still be running. **Terminate** then reported success, and the portal the first call went on to make stayed live
  and billed to you, with no service in WHMCS to manage it.
- Two orders waiting for the same address no longer block each other for good, each refused because of the other. An
  order whose provisioning call was never answered goes first, and otherwise the older one.
- Changing a portal's address while a provisioning call is in doubt no longer leaves behind a portal that call
  made. Create first looks at the old address, links the portal there if it fits the call, and says the address
  was not changed. It also keeps the new address waiting while the call may still be running, for ten minutes
  after it was sent, and while a portal created on the old address since the call might be the call's; the
  message says how to link that portal or set it aside. The in-doubt message now says to keep the address until
  Create has looked.
- Moving a service to another server while a provisioning call is in doubt no longer leaves behind a portal that
  call made. Only the server the call was sent with can look for it, so Create and Terminate ask you to set the
  service's Server back first.
- When you delete a service whose provisioning call Sign.net never answered, the activity log says that a portal
  may exist, and the dashboard lists that portal if Sign.net has it. Its address can be ordered again ten
  minutes after the call, unless the call made a portal there.
- A new WHMCS service given the id of a deleted one no longer takes over, or deletes, that service's live portal.
  Every action on it is refused with a message naming the portal until you click **Unlink (keeps the portal)**,
  and the dashboard lists the portal. Such services are told apart by their order, or by their registration date
  when neither came from an order, as after a database import. A new service of another kind, such as web hosting, has
  no such button, so you can link the portal to another service, or import it, at once. Nor does WHMCS's cron take a
  deleted service's cancellation request for one of the new service.
- The cancellation request a service's portal was deleted for no longer lets **Terminate** delete the service's next
  portal. WHMCS keeps old requests, so an overdue invoice was enough to lose a portal nobody had asked to delete. If a
  service already got its next portal with an earlier version, void the old request: see *Upgrading* in the
  installation guide.
- A service that version 1.1.0 left on a deleted portal, because the **Create** after **Terminate** failed, gets
  its new portal from the next **Create**. If that Create was never answered, **Terminate** looks for the portal it
  may have made instead of reporting success, and the dashboard lists the service.
- A portal that has no owner, which nobody can sign in to, gets the client as its owner when **Create** finds it
  after a lost answer, or when **Link existing portal** finds nobody on it. The service page and **Resend owner
  invite** say how a portal without an owner gets one.
- Two WHMCS installations on one database server, such as a live one and its staging copy, no longer hold up each
  other's **Create**.

**Deleting, suspending and linking**

- A portal deleted in the Sign.net console is recognised again. Sign.net now answers for one in a way earlier
  versions did not know, so Terminate failed every time and the service page showed only a code. **Terminate** and
  **Suspend** succeed for such a portal, every other command says to run Create or Terminate, and the dashboard
  lists the service while its client is still billed.
- A portal Sign.net has moved to another reseller account is no longer reported as deleted.
- An **Unsuspend** you do not run on the service's own page now lifts only the suspension WHMCS made, and reads the
  portal from Sign.net first. That is WHMCS's automatic one, such as after the client pays an overdue invoice, a retry
  from the module queue, or a payment you record. A suspension made in your Sign.net console, whether before
  WHMCS suspended the service or since in place of its own, or one Sign.net made, is left in place, including on
  services an earlier version suspended. A portal that is no longer suspended is left as it is, and the
  unsuspension succeeds. The dashboard lists such services as *Suspended outside WHMCS*, and says that only
  Sign.net can lift a suspension it made.
- A Suspend, Unsuspend or Terminate that runs while **Refresh from Sign.net**, **Check again** or **Retry domain
  attach** waits for Sign.net is no longer undone.
- A termination the product's setting refused is shown on the service page and the dashboard, which also says when
  the portal's users can still sign in.
- **Link existing portal** finds a portal by its address however it is typed, with https:// or accented letters
  too, and by its custom domain. It fills in the portal's own name, owner and DNS records, takes over a portal
  whose WHMCS service was deleted, and works on a service whose earlier portal was deleted.
- On an unlinked service, **Link existing portal** no longer links the earlier portal again when Username and Domain
  name different portals: it says so and links nothing. A service unlinked with an earlier version still has that
  portal's tenant id in its Username, so empty it before you link another portal.
- The address of a portal you moved to another service with **Link existing portal** can be ordered again once
  that portal is deleted, unless its domain was connected. Checkout used to refuse it for good.
- A portal whose service was moved to a product of another kind, such as web hosting, is no longer stuck with that
  service once WHMCS has ended it: you can link the portal to another service, or import it.
- **Create** asks Sign.net for an address whose WHMCS service was deleted, or ended after a move to a product of
  another kind, instead of refusing the order for good in that service's name. Checkout still refuses such an address, because WHMCS cannot tell whether that
  portal is gone: make the order in the admin area.
- **Unlink** works when the server has no API key or its record was deleted, and so does **Terminate** once the
  service has no portal.
- A service moved to another Sign.net server after its portal was deleted or unlinked is recorded on that server
  when **Create** makes its new portal.

**What customers see**

- The welcome email, the service page and the client area list the same DNS records: one CNAME for each name, and
  none once the DNS is verified. Where Sign.net offered several CNAMEs for a name, all of them could be listed,
  though a name can hold only one.
- `{$signnet_domain_ready}` is `yes` only once the portal's DNS is verified. It was `yes` as soon as the address
  was attached, so the welcome email did not say that the portal could not be opened yet. A portal adopted after
  a lost answer has its DNS records in the email too.
- The client area asks for DNS records only while the portal is waiting for its DNS, and offers **Check again**
  until its address is connected.
- A portal that was live stays Active in the client area, with its links, while Sign.net cannot confirm its DNS.
  The client area and the service page say so and list the records to check.
- The client area shows *Unavailable*, not *Setting up*, for a portal whose details could not be read, and *No
  portal* for a service whose portal was unlinked or whose order ended without one.
- A customer whose **Check again** failed was shown text written for administrators. They now read only “We could
  not check your portal's address right now. Please try again later.”, and the reason is in the activity log, in
  an entry starting `Sign.net: "Check again" on service #<id> failed:`.
- **Check again** runs at most once a minute per service, even when two requests arrive at the same moment.
- The client area says what a portal's administrators can do on its Organisation page.
- An add-on's name shows on WHMCS's order form and in the cart exactly as it was typed, ampersands, quotes and tags
  included. Upgrading fixes the names of the configurable options earlier versions made.
- A refused portal address is quoted without unusual characters, and a long one is shortened.

**The dashboard and the addon's pages**

- With several Sign.net servers, the dashboard compares each portal with its own server's list. It used to list
  every portal of the other servers as missing.
- An order that was held or refused leaves the dashboard, and *Needs attention* on its service page, once WHMCS
  cancels or ends its service. Once the service is linked to a portal that already exists, they say only that
  **Create** is still to run. An order held over the allowance is listed by what stopped its last run.
- For a portal whose WHMCS service was deleted, the dashboard always gives its tenant id and what to do with it,
  rather than the last error of a service whose page is gone.
- The dashboard stops listing "Portal address not attached yet" once the service page or the client area has seen
  the address attached.
- For a portal suspended outside WHMCS, the dashboard says that its users cannot sign in and how to open it again.
- The dashboard no longer says *Nothing needs your attention.* in green when a server's portals could not be read
  from Sign.net.
- When the server chosen in the addon's settings is disabled or deleted, the *Sign.net package* list of a product
  uses another active one, as the addon's pages do. It asked the old server, or failed.
- Linking a product that was on another module before no longer takes that module's old settings for the
  over-allowance and termination ones.
- New portals get the support and website URLs exactly as you typed them, ampersands included, and product, product
  group and server group names show as you typed them.
- A failed save of an add-on already attached to a portal still shows what it grants, and a description of several
  lines that the form accepts is no longer refused by Sign.net as too long.

**Connections and errors**

- An API key that may only be used from certain addresses is explained when this server's address is not one of
  them. The plugin waits five minutes before asking again, so it no longer uses up the limit on token requests and
  hides the reason.
- Once Sign.net's limit on access tokens is reached, the plugin asks for none until Sign.net's time is up,
  whichever server's key needs one, and the message says until when.
- When a page or a **Create** waits in vain while another request fetches the access token, it says that Sign.net
  could not be reached, the page still shows the portal's address, and the attempt is recorded as failed, not in
  doubt.
- When something other than Sign.net's API answers, or the API's address redirects, the message says which setting
  of the server to check. **Test Connection** says so when the server's Secure setting is not ticked. When a success
  answer cannot be read, the message says to check your Sign.net console before trying again.
- An action on a portal that is no longer live says it may have been deleted in the Sign.net console, and a refused
  add-on quantity names both limits.
- When a product's package or add-on belongs to another reseller account than the server's API key does, the message
  says so. It said that the package no longer existed, though Sign.net never deletes one.
- A database error shown to an administrator, or written to the module log, no longer repeats the failed statement,
  which could hold a client's name and email address.
- Two people opening the same portal's page at the same moment no longer makes one of them read that the portal is
  unavailable, and a service moved from one Sign.net server to another no longer shows, for up to a minute, what
  the first server's key was told.
- Deleting the folder `modules/servers/signnet` while the addon is active no longer breaks every page of WHMCS. The
  addon's page says which folder is missing and what to do, and the addon can still be deactivated.
- On a new installation, the plugin's first requests no longer fail when several arrive at the same moment.
- The plugin no longer needs PHP's mbstring extension, which its requirements did not list.
- An answer from Sign.net that the plugin could not read could crash PHP itself on 8.1, on 8.2 before 8.2.19 and on
  8.3 before 8.3.7.

## 1.1.0 - 2026-10-06

The first public release.

### Added

- Packages and add-ons can include notarisations.
- The addon's dashboard shows what is used outside packages: your own team's use, and what portals
  used beyond their packages.
- Each release comes with a ready-to-install zip.

### Changed

- The plugin calls Sign.net's reseller console API (`/console/{slug}/reseller/*`), which replaced the
  `/api/v1/reseller/*` API that 1.0 called. Upgrading adds one column to the plugin's token table, and
  existing links between services and portals keep working.
- Access tokens, and the pause after Sign.net refuses a key, are kept per Sign.net address as well as
  per key, so a corrected hostname is tried straight away.
- Test Connection checks the key's scopes before calling Sign.net, and waits out a refused key's
  five-minute pause instead of spending a token request on every click.
- After a lost answer, a portal is adopted only when Sign.net says its hostname is taken.
- Sign.net's refusals are explained in words an administrator can act on.
- A new portal's order makes fewer reads on Sign.net's rate-limited billing endpoints.

### Fixed

- When a package swap fails, or is held over the allowance, the old package is put back with its
  add-ons.
- A swap to an archived package is refused before anything changes, so the portal keeps its carried
  credit.
- Saving a package or add-on in WHMCS keeps the items its form does not show.
- The welcome email shows a portal's name exactly as it was typed.
- The activity log no longer says a replaced add-on is billed twice.

## 1.0.0 - 2026-09-29

The first release, used only inside Sign.net: the provisioning module, the reseller addon, and the
checkout and welcome email hooks.
