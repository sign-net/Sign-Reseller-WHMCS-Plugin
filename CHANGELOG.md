# Changelog

Notable changes to the plugin, newest first. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions follow
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## Unreleased

### Added

- The dashboard lists a live portal whose WHMCS service is Cancelled, Terminated or Fraud, and the
  service page now flags one on a Fraud service too.
- When an order or a change of plan is confirmed past your allowance, by your approval or because the
  product confirms automatically, the activity log says by how much.

### Changed

- **Link existing portal** names the linked portal's owner in the activity log, so you can check
  that it is the client's.
- While Sign.net is rate limiting, failing or out of reach, the service page and the client area
  wait before asking about a portal again: a minute, or as long as Sign.net asks, up to an hour.
  **Refresh from Sign.net** still asks at once.
- Sign.net now frees the address of a deleted portal whose domain was never connected, so the plugin
  no longer refuses such an address. It also lets go of the address of an order that was cancelled
  before it got a portal.
- **Create** on a service whose portal was deleted gives it a new portal, and **Link existing portal**
  can link it to another.
- A change of package or add-ons is checked as a whole before anything changes. One that would go past
  your allowance is held, and the portal keeps its package, its add-ons and the credit it carries.
- An approval covers no more than the figures it was given for. An order or a change that would go
  further past your allowance by then is held again.
- An order that cannot be sold, because its package or an add-on is archived or your reseller account is
  on no plan, now stops before the portal is made on products that confirm automatically too.
- A configurable option's maximum quantity must now be 1 or more, because WHMCS reads 0 as no
  limit. To stop selling an add-on, untick every product it is offered on.
- An add-on whose code holds anything but the letters A to Z, digits, hyphens and underscores can no
  longer be made into a configurable option, and the page says why. Options that already exist keep
  working.
- The module writes a portal's tenant id and address to its WHMCS service only when they are in the
  form Sign.net issues them. Otherwise the command says so and leaves the service's Username and
  Domain as they were.
- **Unlink (keeps the portal)** names the portal's tenant id in the activity log, so WHMCS keeps a
  record of which portal was let go.
- Upgrading adds five columns to the plugin's service table, and records the WHMCS order of each
  existing link's service.

### Fixed

- A portal deleted in the Sign.net console is recognised again. Sign.net now answers for one in a way
  earlier versions did not know, so Terminate failed every time and the service page showed only a
  code. **Terminate** and **Suspend** succeed for such a portal, every other command says to run Create
  or Terminate, and the dashboard lists the service while its client is still billed.
- An API key that may only be used from certain addresses is explained when this server's address is not
  one of them. The plugin waits five minutes before asking again, so it no longer uses up the limit on
  token requests and hides the reason.
- An order past Sign.net's limit on live portals says so, instead of showing a code.
- An order or a change of plan that fits your allowance exactly is no longer held. What a portal's people
  already use was counted against it twice, so your last seats could not be sold, and neither could a swap
  for a package of the same size.
- When Sign.net limits how often packages can be assigned, a change of plan waits up to a minute and goes
  on, instead of leaving the portal without its package.
- When Sign.net's answer to part of a change of plan is lost, the plugin reads what the portal holds and
  finishes the change.
- When Sign.net refuses an add-on's new quantity, the portal gets back the quantity it had. The message
  about any change that fails says how the portal was left, including when the package put back gives
  other quantities than before.
- With several Sign.net servers, the dashboard compares each portal with its own server's list. It used
  to list every portal of the other servers as missing.
- A portal Sign.net has moved to another reseller account is no longer reported as deleted.
- 1.1.0's notes said that after a lost answer a portal is adopted only when Sign.net says its
  hostname is taken, which was not what the plugin did. A portal is now adopted only when it fits
  the lost call: it is on the address the call asked for, it was created after the call was sent,
  and it is owned by the email address the call gave, even if the client's has changed since. A
  portal with no owner yet is adopted only on a later run than the call's, and no portal is adopted
  while another service has a call in doubt for the same address. Any other portal on that address
  is reported as already in use.
- When getting an access token or the reseller's console address fails before a portal is
  requested, the attempt is recorded as failed, not in doubt, so the next Create requests the portal
  instead of looking for one.
- Changing a portal's address while a provisioning call is in doubt no longer leaves behind a portal
  that call made. Create first looks at the old address, links the portal there if it fits the
  call, and says the address was not changed. It also keeps the new address waiting while the call
  may still be running, for ten minutes after it was sent, and while a portal created on the old
  address since the call might be the call's; the message says how to link that portal or set it
  aside. The in-doubt message now says to keep the address until Create has looked.
- A portal adopted after a lost answer has its DNS records in the welcome email, as a new portal
  does.
- An over-allowance approval covers only the run it starts. A run that failed or was held again used
  to keep it, and a later change of plan, such as an upgrade the customer paid for, was then
  confirmed past the allowance without a new approval.
- WHMCS's automatic unsuspension, such as after the client pays an overdue invoice, now lifts only
  the suspension WHMCS made, and reads the portal from Sign.net first. A suspension made in your
  Sign.net console, whether before WHMCS suspended the service or since in place of its own, or
  one Sign.net made, is left in place, including on services an earlier version suspended. An
  administrator's **Unsuspend** lifts one made in your console, and so does a payment you record in
  the admin area. A portal that is no longer suspended is left as it is, and the unsuspension
  succeeds. The dashboard lists such services as *Suspended outside WHMCS*, and says that only
  Sign.net can lift a suspension it made.
- A new WHMCS service given the id of a deleted service, as MySQL 5.7 can after a restart, no longer
  takes over that service's live portal. Every action on it is refused with a message naming the
  portal until you click **Unlink (keeps the portal)**, and the dashboard lists the portal. Note
  the old portal's tenant id before you unlink it: WHMCS then lists it nowhere, though Unlink's
  activity log entry names it.
- A customer whose **Check again** failed was shown text written for administrators. They now read
  only “We could not check your portal's address right now. Please try again later.”, and the
  reason is in the activity log, in an entry starting
  `Sign.net: "Check again" on service #<id> failed:`.
- **Check again** runs at most once a minute per service, even when two requests arrive at the same
  moment, and a check that fails counts against the minute too.
- An add-on's name shows on WHMCS's order form and in the cart exactly as it was typed, ampersands,
  quotes and tags included. Upgrading fixes the names of the configurable options earlier versions
  made.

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
