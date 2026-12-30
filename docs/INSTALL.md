# Installing and running Sign.net Reseller for WHMCS

This guide takes you from a fresh WHMCS to selling your first Sign.net portal, then covers
day-to-day operation. It assumes WHMCS 8.13, 9.0 or 9.1.

**Before you start**, have these from Sign.net:

- the API host, for example `api-app.sign.net`;
- an API key (`snk_live_…`; one from a Sign.net staging deployment starts `snk_test_…`) with the
  scopes `reseller:read`, `reseller:provision` and `reseller:packages`. You create keys in the
  Sign.net reseller console, and each key is shown only once;
- a Sign.net plan on your reseller account. Without one, Sign.net refuses to assign packages.

If the key may only be used from certain addresses, the address your WHMCS server connects from must
be one of them.

## 1. Upload the files

Download `signnet-whmcs-plugin-<version>.zip` from the
[latest release](https://github.com/sign-net/Sign-Reseller-WHMCS-Plugin/releases/latest) and unzip it.
Copy the two module folders inside it into your WHMCS root, keeping their paths:

```
modules/servers/signnet/             → <whmcs>/modules/servers/signnet/
modules/addons/signnet_reseller/     → <whmcs>/modules/addons/signnet_reseller/
```

Nothing else is needed. The plugin loads its own classes and uses no Composer at runtime.

## 2. Activate the addon

1. **System Settings → Addon Modules → Sign.net Reseller → Activate.** This creates the plugin's
   tables and the "Sign.net Portal Welcome" email template. If you have limited WHMCS's database user, as WHMCS
   suggests for daily use, give it back the `ALTER`, `CREATE` and `INDEX` privileges first. If the first
   activation answers that a command was denied, give them back, delete the table `mod_signnet_services`, which is
   still empty, and activate again. Without that, the table stays as it was made, without its keys.
2. **Configure**: give your admin roles access, then set:
   - **Sign.net server**: the server the addon's pages use. Leave it on the first Sign.net server
     unless you have several.
   - **Portal defaults**: the support and website URLs and the colours (`#rrggbb`) every new portal
     starts with. Without a support URL, portals link to Sign.net's help centre or show no help link;
     without a website URL, their emails link to the portal's own address. Set both before you sell:
     they count only for portals made afterwards, and cannot be changed for a portal later. A colour
     left blank keeps Sign.net's own. Customers can change their portal's look later from its
     Organisation page, or in WHMCS if the product offers it.
   - **New portals' logos**: the address of one of your portals that has your logos on it. New portals on
     the same Sign.net server start with the same ones. Left blank, they show Sign.net's own logo until
     someone uploads another.
   - **Logo upload address**: where the plugin sends logos, for every Sign.net server you have. Left blank,
     they go where Sign.net's API says. When it names no address they go to the server's own, which may
     refuse files, so upload a logo yourself, on the **Portals** tab, before you let customers do it. If it
     is refused before it reaches Sign.net's API, ask Sign.net for a logo upload address and enter it here:
     `https://` and a host, nothing after it.
   - **Low allowance warning (%)**: below this percentage of an allowance item left, the
     dashboard warns you.

Deactivating the addon never deletes the plugin's tables, so your links between services and
portals survive a deactivate and reactivate. The settings above are WHMCS's to keep: check them after
you activate the addon again.

## 3. Add the Sign.net server

**System Settings → Servers → Add New Server**:

| Field | Value |
|---|---|
| Name | Anything, for example *Sign.net* |
| Hostname | The API host, for example `api-app.sign.net` (no `https://` needed) |
| Module | **Sign.net Private Label** |
| Password | Your `snk_…` API key. WHMCS stores it encrypted. |
| Secure | Ticked (SSL). Leave the port blank for 443. |

Click **Test Connection**. It tells you if the key is refused, lacks a scope, or your account has
no Sign.net plan. After a refusal it waits five minutes before asking Sign.net about that key at
that address again; a corrected key or hostname is tried straight away. Then add the server to a
server group for your products.

## 4. Create packages and products

Open **Addons → Sign.net Reseller → Packages**.

1. **New package**: a code (permanent: a code can never be reused, even after the package is
   archived), a name, the billing cycle and price you sell it at, and what it includes:
   - **Documents and notarisations** are given for each cycle of *your own Sign.net plan*, whatever
     billing cycle you choose for the package. On an annual plan, a package billed monthly gives its
     documents once a year, not every month. The addon warns you when the two cycles differ. If your
     plan is billed once, they are given once and never renew.
   - **Seats and templates** are how many a portal may have at once. The portal's owner takes one
     seat. Without templates, nobody on the portal can make one.
   - A portal may notarise every document unless its sender chooses not to, so expect about one
     notarisation per document. A portal given no notarisations notarises from your own allowance.
   - **Overage bundles** are a note for yourself. Neither Sign.net nor WHMCS charges your customers
     for them.

   Changing a package's quantities later only affects portals that get it afterwards. Those that hold
   it already keep what they were given, from cycle to cycle; the package's edit page says how many
   there are. To change what they hold, move their services to a product that sells another package.
2. On the package's row, click **WHMCS product**, choose a product group, then **Create product**.
   The addon creates a product that:
   - uses the Sign.net Private Label module with this package;
   - is set up automatically when the order is paid;
   - sends the "Sign.net Portal Welcome" email;
   - is priced from the package;
   - asks the customer for **Portal address** (required) and **Portal name** on the order form.

   Or choose one of your existing products and click **Link product** to make it sell the package.
   The list holds your products with no module, and those already on this one. Linking replaces a
   product's module and its settings, so take a product off any other module in WHMCS first.

To set a product up by hand instead, open its **Module Settings** tab, choose *Sign.net Private
Label*, and add two text custom fields: `Portal address` (required, shown on the order form) and
`Portal name` (optional). To show customers other wording, keep the name before a `|`, as in
`Portal address|Your portal's address`.

Sign.net prices each package and add-on in one currency, and the addon prices the products and options
it creates in that currency only. If your WHMCS has more, it names those without a price: enter them
yourself, on the product's **Pricing** tab or in the option group. The addon never guesses an exchange
rate, but WHMCS can work out products' prices from those in its default currency (**System Settings →
Currencies → Update Product Prices**).

To stop selling a package, retire its product: tick **Retired** on the product's **Details** tab.
WHMCS then takes no new orders for it, except through WHMCS's own API, and your customers who have it
keep it. Archiving the package in the addon also leaves it with the portals that hold it, but WHMCS
goes on selling the product and its orders fail. The Packages page names each product that still sells
an archived package.

### The product's Module Settings

| Setting | Choices |
|---|---|
| **Sign.net package** | Your active packages, read live from Sign.net, and any archived one a product still sells, marked *(archived)*. |
| **Orders over the allowance** | *Hold for approval* (default): an order that would take you past your Sign.net allowance waits, and nothing is created until you approve it. *Confirm automatically*: it goes ahead, and the activity log says how far past the allowance it went. Sign.net bills you for the excess in whole bundles, for the items your plan sells extra of; see [Your allowance](#your-allowance). |
| **Automated termination** | When **Terminate** may delete a portal, whoever runs it: the cron, WHMCS's module queue or you. *Only after a cancellation request* (default): when the client asked to cancel. *Always*: on any termination, overdue ones included. *Never*: not on its own. **Allow deletion** on the service page lets one Terminate through that the setting refuses (see [Terminating](#terminating)). |
| **Usage** | Whether customers see how much of their package their portal has used. *Not shown to customers* (default). *Shown to customers*. *Shown to customers, and extra use counted for charging*: WHMCS can also bill them for what goes past the package; see [Charge for extra use](#7-charge-for-extra-use-optional). You see it yourself whichever you choose. |
| **People on the portal** | Whether customers manage the people on their portal from WHMCS, without signing in to the portal. *Not shown to customers* (default). *Customers can add people while they have seats free*. *Customers can add any number of people*: past their package's seats too. Sign.net bills you for every seat past your allowance, so charge for extra seats before you choose this one. Whichever you choose, the portal's own administrators can also invite people on the portal itself, past its seats too. |
| **Colours and logos** | Whether customers change their portal's colours and logos from WHMCS. *Not shown to customers* (default). *Customers can change them*. |

The last three are off until you choose otherwise, on the products you already sell too. A product you create from
the Packages page asks for them on its form.

## 5. Sell add-ons (optional)

Open **Addons → Sign.net Reseller → Add-ons**. Create one with **New add-on** (for example 5 extra
seats). Then click **Configurable option** on its row, set the most units one order can take (1 or
more: WHMCS reads 0 as no limit), tick the products that offer it, and click **Create configurable
option**. The customer chooses a quantity when ordering, or later if you allow it (see
[Plan changes](#plan-changes)), and the module attaches that many units to their portal. To stop selling
an add-on, open its **Configurable option** again, untick every product, and click **Save**. If customers
already have it, hide the option in its option group instead: WHMCS then stops offering it, but keeps it
for them. Archiving an add-on does neither, and orders for an archived one fail: the Add-ons page names
the products that still offer it. It also points out an option without a maximum.

WHMCS charges an option whenever it bills the product. So a one-time add-on is offered only on one-time
products, and every other add-on only on recurring ones: on the wrong kind, the add-on would be charged
again every month, for one month only, or not at all. An add-on's billing cycle cannot be changed, so
choose it with that in mind.

Do not sell extras as WHMCS's own product add-ons with this module in their *Module Settings*. WHMCS runs the
module for such an add-on on the service it belongs to, so suspending or ending the add-on would suspend or
delete the customer's whole portal. The plugin refuses every command run that way.

The configurable option is named `addon_<CODE>|<Name>`. Keep the part before the `|`: it is how the
module finds the add-on, which is also why only an add-on whose code is made of the letters A to Z,
digits, hyphens and underscores can be sold this way. Once an add-on has been attached to any
portal, what it grants is fixed; its price can still change. The documents and notarisations it
grants are given for each cycle of your own Sign.net plan, as a package's are.

## 6. The welcome email

The "Sign.net Portal Welcome" template (**System Settings → Email Templates**, *Product* group) can
use these merge fields:

| Merge field | |
|---|---|
| `{$signnet_portal_url}` | `https://` and the portal address |
| `{$signnet_portal_name}` | The portal's name |
| `{$signnet_portal_host}` | The portal address |
| `{$signnet_owner_email}` | The owner's email, where Sign.net sends the set-password link |
| `{$signnet_dns_records}` | The DNS records the customer still has to create, one per line. Empty once the DNS is verified |
| `{$signnet_domain_ready}` | `yes` once the portal opens at its address: Sign.net has attached the address and verified its DNS. Until then `no` |

The text the plugin installs does not name Sign.net, because your customers may not know that name. Edit it as you
like: upgrading never changes it.

Sign.net emails the portal's owner a link to set a password, in an email of its own from the portal's
name. The link opens on the portal, so it works only once the DNS record is in place, and for 24 hours after
it was sent. If it has expired, or stops working, the owner can ask for a new password on the portal's sign-in
page, or you can click **Resend owner invite** on the service.

## 7. Charge for extra use (optional)

WHMCS can bill customers for what their portals use past their package, with its own usage billing. The plugin
counts; which extras you charge for, and at what price, is yours to choose. Until you do both steps below, nobody
is charged.

1. On the product's **Module Settings** tab, set **Usage** to *Shown to customers, and extra use counted for
   charging*, then save.
2. On the same tab, toggle each metric you want to charge for to **On**, click **Configure Pricing**, enter your
   price in each currency, and save the product. Only use past the package is counted, so leave out WHMCS's own
   included quantity.

   | Metric | What it counts |
   |---|---|
   | **Extra documents**, **Extra notarisations** | How many were used past the package in each calendar month |
   | **Extra seats**, **Extra templates** | How many the portal has past its package when WHMCS last read it |

WHMCS puts them on the service's renewal invoices, as long as **Enable Metric Usage Invoicing** is on (**System
Settings → General Settings → Invoices**). It invoices completed months at each renewal, so sell these products
monthly: on a yearly one, the customer would wait up to a year for the charge. When a service ends, WHMCS writes a
last invoice for what is not invoiced yet. Customers see the metrics you turned on, on the service's own page.

Extra seats and templates are charged for how many there are when WHMCS makes the invoice. Sign.net bills you for
the most seats a portal held at once in your cycle, so allow for that in your price.

What counts as extra:

- **Documents and notarisations** past what the package and its add-ons give for the cycle of *your own Sign.net
  plan*, together with what the portal had left from earlier cycles. That counts once Sign.net has made up its bill
  for the cycle it is from, which can be some days into the next. If a package gives no notarisations, every one is
  extra: expect about one for each document. A smaller package counts from the next cycle, as it does on your
  Sign.net bill.
- Never what the portal still had when it was used. Another package ends what was left from earlier cycles, but your
  customer does not pay for what that covered until then: it comes off your allowance.
- **Seats and templates** past what the package and its add-ons give now, until the portal is deleted.
- Nothing used before you set the product to count it: documents and notarisations count from the next time the
  plugin reads Sign.net. Seats and templates a portal already has past its package then are extra from that
  reading on.
- Nothing while an order or a change of plan waits for your approval, or has failed. If you give a service another
  product yourself, run **Change Package** at once: until then its portal counts against the package it still holds.
  A package that gives nothing at all looks like no package, so give each at least one seat.

When a bigger package covers what a customer was already charged for, nothing is refunded: that much of their later
extra use is free instead.

The plugin reads what your portals used about once an hour, when WHMCS's cron runs, and WHMCS collects it twice a
day. What is used between the last reading of your cycle and its end is not counted, so keep the cron running.
**Refresh Now**, beside the metrics on the service page, collects it at once, and asks Sign.net again if the
last reading is more than five minutes old. When the plugin cannot answer WHMCS, the activity log says why: "Sign.net:
usage could not be given to WHMCS: …". Before you turn a metric on for a product that already has services, look at
*Unbilled Usage* there: WHMCS may bill what it has collected so far.

## 8. Your customers' language (optional)

What your customers read from the plugin is in English: on their service's page, on its pages for people, colours and
logos, and at checkout. You can translate it, or put it in your own words, in WHMCS's override files, which are in
`lang/overrides`. No update touches those, and a text you leave out shows in English.

1. Open `modules/servers/signnet/texts.php` and find the words you see on the page. It holds every text, each on a
   line of its own. Do not change them there: an update replaces the file.
2. Open WHMCS's override file for the language, such as `lang/overrides/french.php`, and keep a copy of it as it is.
   If there is none, make a file with the same name as the language's file in WHMCS's `lang` folder, and with `<?php`
   as its first line. Make the folder `overrides` too if it is missing. WHMCS must have the language first: one it does
   not come with, such as Polish or Japanese, you add as
   [Adding a Language](https://developers.whmcs.com/languages/adding-a-language) says.
3. Copy the text's line to the end of your file, above the `?>` if it ends with one, and change what stands between
   the double quotes:

   ```php
   $_LANG['signnet_overview_open'] = "Ouvrir le portail";
   $_LANG['signnet_people_count'] = "Personnes sur votre portail : :count.";
   ```

4. Save it as UTF-8 without a byte order mark. Then sign in as a test client, not as a customer, and look at a
   service's page in that language: add `&language=french` to its address. A quote or a semicolon left out can stop
   your whole client area in that language. WHMCS may keep the language for the client you are signed in as, and write
   to them in it: `&language=english` changes it back.

To put the English in your own words, do the same in `lang/overrides/english.php`.

- **Keep the words that start with a colon**, such as `:count`. The plugin puts a number, a name or an address there.
  They can stand anywhere in your sentence.
- **Write plain text.** A tag such as `<b>` shows as you typed it. Do not use `"`, `$` or `\`: they have a meaning in
  PHP.
- **If you put the English in other words**, copy those lines into your files for other languages too. A text that has
  no line there can show in the plugin's own English.
- **If an update of WHMCS gives a language's file another name**, give yours that name too.

WHMCS, not the plugin, shows the rest, so you translate that in WHMCS:

| What customers read | Where you translate it |
|---|---|
| **Portal address** and **Portal name** on the order form, and what stands under them | Tick **Dynamic Field Translations** (**System Settings → General Settings → Localisation**), then click **Translate** beside the field on the product's **Custom Fields** tab. In every language, keep the field's own name and a `\|` before yours, as in `Portal address\|Adresse du portail`: the plugin finds the field by it. Without them, an order in that language may be paid for and then fail. |
| Your products' names and descriptions | The same way, on the product's **Details** tab |
| The *Sign.net Portal Welcome* email | **System Settings → Email Templates**: add the language under **Manage Languages**, then open the email and write it in that language |
| Add-ons on the order form | Nowhere: an option's name, the part after the `\|`, is the same in every language |
| Dates | WHMCS's *Client Date Format* (**System Settings → General Settings → Localisation**), the same in every language |

The names of packages and add-ons on the service's page are those they have in Sign.net. The names of the usage metrics
stay in English, and so do your own pages in the admin area. The portal itself, and the emails Sign.net sends, do not
change.

## What your customer sees

The plugin's own words are in English until you [translate them](#8-your-customers-language-optional).

On the service's Overview in the client area:

- WHMCS's own line with the portal's address. The plugin hides the *Username* and *Server Name* lines that
  WHMCS shows for other products: they would hold the portal's tenant id and Sign.net's API host;
- the portal's name, address and state:
  - *Setting up*: there is no portal yet;
  - *No portal*: there is none, and none is on its way. You unlinked the portal, or the service ended without
    one;
  - *DNS pending*: the portal is made, and opens once its DNS records are in place;
  - *Active*: the portal opens at its address. A portal that has been live stays *Active* when Sign.net
    cannot confirm its DNS for a while; the page then lists its DNS records to check;
  - *Suspended*: nobody can sign in to the portal;
  - *Deleted*: the portal has been deleted;
  - *Unavailable*: Sign.net could not be asked just now, so the state is not known;
- the DNS records to create with their DNS provider, each with a Copy button, and **Check again**
  (at most once a minute). A check that fails only tells the customer it could not be done; the
  reason goes to the activity log;
- their package and add-ons. If the product shows usage, also how much of the package the portal has used:
  documents and notarisations since your Sign.net cycle began, seats and templates in use now. When a fifth or
  less is left of the first two, or no seat or template is free, it says *Running low* and links to WHMCS's
  upgrade page. If the product has no upgrades, it says to contact you instead. Past the package, it says how many
  over. A package's only seat never counts as running low, since the portal's owner has it from the start;
- once the portal is live: **Open portal**, and a link to its Organisation page, where the portal's
  administrators change its colours and logos, and invite and remove people;
- if the product offers them, links to two pages of their own:
  - **People**: everyone on the portal, a form to add one person or paste a list, and buttons to remove someone or
    email them a new link to set a password. It is there once the portal's address works, because until then
    that link would not open. The owner and administrators cannot be removed here: Sign.net does not allow it;
  - **Colours and logos**: the portal's logos and six colours.

These two pages are for the client's account owner, and for users the owner gave WHMCS's permission to manage
products (`manageproducts`). An administrator signed in as the client sees them too. Everyone else sees no links to
them. The activity log records each change a customer makes there, and why one failed.

## Running it

### The service page

The **Sign.net** fields show what Sign.net reports about the portal: status, owner, package and
add-ons, users, and the domain with any DNS records still missing. They also list anything that
needs you, for example a held order, a failed call, or WHMCS saying *Active* while the portal is
suspended. The fields refresh at most once a minute. While Sign.net is rate limiting, failing or out
of reach, this page and the client area wait before asking again: a minute, or as long as Sign.net
asks, up to an hour. **Refresh from Sign.net** reads them now. *Usage* is read less often, for all your
portals at once: about once an hour, and by **Refresh from Sign.net**. Neither page waits long for an answer:
the client area gives up after ten seconds, and this page after 25. They then show what WHMCS knows of
the portal.

While a new portal waits for its DNS records, WHMCS's cron asks Sign.net about it too, at most once an hour, so
one whose client has added them is noticed without anyone opening its service. Each run asks about up to five
portals, in no fixed order, so each gets its turn.

*Live before; Sign.net cannot confirm its DNS right now* beside the domain means that the portal has been
live and Sign.net no longer says so. Its DNS may have changed, or Sign.net may only be unable to read its
hosting for a moment. If the portal does not open, check that the DNS records shown there are still in
place, then click **Retry domain attach**.

| Button | Use it when |
|---|---|
| **Apply plan** | The portal's package or add-ons don't match the service, for example after changing the product's package. |
| **Approve over-allowance & retry** | An order or a change of plan is held over your allowance and you want it to go ahead. The approval covers only the run it starts, and only the figures it was held with: if that run fails, or would go further past your allowance by then, approve again. |
| **Retry domain attach** | The domain shows *Not attached*, or a portal that was live no longer opens although its DNS records are in place. |
| **Resend owner invite** | The owner's set-password link expired, or the dashboard says *The owner was not emailed*: Sign.net made the portal but could not send its owner the link. Sign.net limits how often it emails a person the link; a refusal says how long to wait. |
| **Allow deletion** | You want to delete a portal its product protects. It deletes nothing itself: run **Terminate** within an hour (see [Terminating](#terminating)). |
| **Link existing portal** | The portal already exists in Sign.net, for example one you made in the reseller console, or one whose WHMCS service was deleted. To make a new service for it, import it instead: see [Portals you already have](#portals-you-already-have). To link it to this one, put its tenant id in the service's *Username* field, or its address or custom domain in *Domain*, save, then click. The client area and the welcome email then show the portal's own name, owner and DNS records. The activity log names the owner too, so you can check it is the client's: linking does not change the owner. A portal with no users at all has none, so the client becomes its owner, and Sign.net emails them a link to set their password. If the service is still *Pending*, run **Create** next: the portal gets the package the service sells, and WHMCS activates the service and sends the welcome email. If the product counts extra use for charging, that starts now if the portal holds what the service sells, and otherwise once **Create** or **Apply plan** has given it that. |
| **Unlink (keeps the portal)** | This service should stop managing its portal, for example to manage another one. The portal itself is left as it is. The service's *Username* no longer holds its tenant id, which the activity log keeps. Sign.net is not asked, so this works after you revoke the API key or delete the server too, and so does **Terminate** once the service has no portal. |

### Portals you already have

A portal you sold before you installed the plugin, or made in your Sign.net console, has no service that manages it.
An import makes one. Before you start:

- **If a WHMCS service already bills your client for the portal, do not import it.** Keep that service and link it, as
  *When a service already has the portal* below says. If they pay for the portal in WHMCS in another way, such as a
  product addon, end that first. Otherwise they are billed twice.
- **Make sure that a product sells the portal's package**, and the add-ons it holds, at a price in the client's
  currency: see [section 4](#4-create-packages-and-products) and [section 5](#5-sell-add-ons-optional).
- **If another WHMCS uses the same Sign.net account**, such as a test copy, its portals are on the list too. Do not
  import those: both would then bill, suspend and end them.

1. Open **Addons → Sign.net Reseller → Portals** and click **Import existing portals**. It lists the portals no
   service in this WHMCS manages, with each one's owner, package and the day it was made. Click **Import** beside one.
2. Choose the client it belongs to. The page looks for the portal's owner among your clients first, but never chooses
   for you: whoever you choose controls the portal from WHMCS, as far as its product allows. Anyone can register in
   WHMCS under any name and email address, so make sure that they are who you think. Someone who is not a client yet
   has to be added in WHMCS first. WHMCS emails them a welcome unless you untick it.
3. Choose a product and billing cycle, the day the client's next payment is due (tomorrow or later), and a payment
   method. WHMCS makes the invoice and emails it some days before that day: 14, unless you changed it under
   **System Settings → Automation Settings**. For a nearer day, it does so on its next daily run. If you have already
   invoiced that payment, give the due date after it.
4. Click **Import this portal**.

The client then has an accepted order and an active service, registered today and linked to the portal. The import
itself asks WHMCS for no invoice and no email to the client, and changes nothing in the portal. To tell the client
about it, write to them yourself. The product's welcome email does not fit: it says that a link to set a password is on
its way, which is true only if nobody was on the portal.

- **The price** is the product's, in the client's currency. Add-ons the portal holds are added at your prices. The page
  names those WHMCS bills nothing for, because the product does not sell them or they have no price in that currency
  for the billing cycle you chose. To bill for those, or to bill another amount, change *Recurring Amount* on the
  service afterwards.
- **The products** on offer are the recurring and free ones that sell a package, hidden and retired ones too. A
  recurring one needs a price in the client's currency. Those that sell the package the portal holds come first. If you
  choose another, the portal keeps its own package until you click **Apply plan** on the service, and the dashboard
  lists it until then. For a product paid once, place the order yourself and use **Link existing portal**. A product's
  *Recurring Cycles Limit* and *Auto Terminate/Fixed Term* count from the import, not from when you first sold the
  portal.
- **A portal nobody is on** gets the client as its owner, once you tick the box that says so, and Sign.net emails them
  a link to set their password. An import changes nothing else in a portal.
- **When a service already has the portal**, the list names it in place of **Import**. It finds one by what the plugin
  recorded, by the portal's address in *Domain*, or in the *Portal address* of an order that has no portal yet, or by
  its tenant id in *Username*, and nowhere else, so look through the client's services yourself. If WHMCS has ended the
  service, the list says to click **Unlink (keeps the portal)** on it first. If Sign.net never answered the service's
  **Create**, which may have made the portal, the list says so: run **Create** on it again. Otherwise, if the portal is
  that client's, make sure that the service's product sells a package: link the product to one on the Packages tab or,
  if it uses another module, move the service to a product that does. Then put the portal's address in the service's
  *Domain*, or its tenant id in *Username*, choose the Sign.net server, save, and click **Link existing portal**.
- **If an import stops part way**, the page says why, and which order and service WHMCS had made by then. WHMCS's
  activity log keeps that, and the dashboard lists the service. If the import could not tell which service WHMCS
  made, as when the client orders the same product in that moment, the page and the log say how to find it instead,
  and the dashboard does not list it. Cancel the order, then import the portal again. The portal stays as it is,
  unless Sign.net had made the client its owner by then. If the import stops for the same reason again, finish it by
  hand. Accept the order, if it is still pending, with *Run Module Create* and the welcome email unticked. On the
  service, set *Status* to Active, *Server* to your Sign.net server, *Next Due Date* to the day the client's next
  payment is due, and how many of each add-on the portal holds, then save with *Auto Recalculate on Save* ticked.
  Last, click **Link existing portal**.
- **If the page breaks off before it says anything**, the import may still be running. Open the list again five minutes
  after you began. If the portal is no longer on it, the import finished, so leave its order alone. If it still is, the
  list says what to do.
- **To undo a finished import**, click **Unlink (keeps the portal)** on the service first, then cancel its order. If you
  cancel the order first, WHMCS runs **Terminate**, which deletes the portal for good if the product's *Automated
  termination* is *Always*.
- **If you chose the wrong client**, move the service to the right one in WHMCS. That changes nothing in the portal. An
  invoice WHMCS has already made stays with the first client: cancel it, and move the service's *Next Due Date* by a
  day so that WHMCS invoices the right one. If they pay in another currency, save the service with *Auto Recalculate on
  Save* ticked. If the import made the wrong client the portal's owner, first read
  [A service that changes hands](#a-service-that-changes-hands).
- **Extra use**, if the product counts it for charging, is counted from the import on, or from **Apply plan** when the
  portal does not hold what the service sells.
- **Your administrator role** needs WHMCS's permission *Add New Order*. WHMCS may tell your own staff about the order,
  as about any other.

### A service that changes hands

Moving a service to another client in WHMCS changes nothing in the portal: the client who ordered it stays its
owner, and goes on getting in. The service page then says beside *Owner* that this is not the client's email
address. Nor can you change the owner from WHMCS or your Sign.net console, or take away an administrator's
access. So before you move the service, have the owner do both on the portal's Organisation page: add the new
client as an administrator, then hand the portal over to them. The new owner can remove the former one
afterwards.

### People, colours and logos

**Addons → Sign.net Reseller → Portals** lists the live portals WHMCS manages, with what each has used of its
package. **People** and **Colours and logos** there, or **Manage the portal** on a service's page, open the same two
pages customers can be given, whatever the product offers its customers:

- **People**: add a person, or paste up to 100 at a time from a spreadsheet; remove someone; email someone a new
  link to set a password. You can also make someone an administrator of the portal, new or already on it, which
  nobody can take back from WHMCS. You may go past the package's seats: each person past them counts against your
  own allowance.
- **Colours and logos**: the portal's logos and colours. The service page says *Logos: Not uploaded* when Sign.net
  has no record of a logo uploaded for the portal, which then probably shows Sign.net's own.

**Where new owners ask for help**, also on the Portals tab, sets the email address and web page that Sign.net's
welcome email gives every new portal's owner. It is one contact for all portals on the Sign.net server the addon uses.

### Your allowance

The addon's dashboard shows what your Sign.net plan includes and what is left of it. **Remaining** is
what you can still promise to portals now. Your Sign.net bill is worked out differently: for each
portal it counts the most the portal was given in the cycle, or what it used if that is more, deleted
portals included. So deleting a portal, or moving it to a smaller package, frees allowance at once but
lowers your bill only from the next cycle, or not at all if your plan is billed once. **Past the
allowance** says what happens to more than your plan includes: Sign.net bills it in whole bundles, or
does not bill it and may refuse it.

**Points and credit**, below it, shows the points pool your plan fills: with documents and notarisations each
cycle, and with seats and templates once. It says how many of each it has left, and what they are worth in Sign.net
points. Assigning a package moves its units to the portal. What your own team uses comes out of the pool, and so does
what portals without a package use, and each notarisation of a portal whose package gives none. What a portal uses
past its package does not: it comes off your allowance, so *Units left* and *Remaining* can differ. What a cycle
leaves of documents and notarisations carries over, then lapses: the dashboard lists what lapses within seven days,
in your pool and in each portal.

**Portals that may need more** lists those with a fifth or less of their documents or notarisations left, or no
free seat or template: customers to offer a bigger package or an add-on. A package's only seat does not count,
since the portal's owner takes it. The list goes by what the cron last read, about once an hour.

### Held orders

A held order stays *Pending*. Its Create failed with a message that starts `[signnet:held]` and says
by how much it goes past your allowance and how Sign.net bills that. It appears in WHMCS's module
queue and on the addon's dashboard. Approve it from the service page, or ask Sign.net to raise your
allowance and run **Create** again. A new portal always needs a seat, for its owner, even when its
package gives none.

An upgrade or a change of add-ons is held the same way, and the portal keeps the plan it has until you
approve the change, or ask Sign.net to raise your allowance and click **Apply plan**.

### Plan changes

A new package or add-on quantity reaches the portal as soon as WHMCS runs **Change Package**: when a
customer's upgrade order is paid, or when you run it yourself.

Your Sign.net bill does not follow it down: it counts the most the portal held in each cycle of your own
Sign.net plan (see [Your allowance](#your-allowance)). So a smaller package or fewer add-ons lowers it only from
the next cycle, and moving between two packages counts the larger one, never both.

Another package also ends the documents and notarisations the portal had left from earlier cycles, so even a larger
one can leave it with less until the next cycle. An add-on keeps them.

WHMCS works the other way: when a customer downgrades, it credits them for the unused time at the old
price. To avoid paying Sign.net for a package you have already refunded:

- On each product's **Upgrades** tab, choose only products with larger packages.
- Leave **Configurable Options** on that tab unticked, unless customers may change their add-ons
  themselves: it lets them lower a quantity as well as raise it.
- Turn off **Credit on Downgrade** (**System Settings → General Settings → Credit**). It applies to every
  product in your WHMCS, not only these.

You can still move a customer to a smaller package yourself, on the service page.

### Suspensions

Suspending signs everyone on the portal out and blocks sign-in. Their documents and the package are
kept, so the package still counts on your Sign.net bill; terminating ends that, from your plan's next
cycle. WHMCS's suspension reason is passed to Sign.net, where you and Sign.net staff can see it; the
portal's people never do. If Sign.net itself suspended a portal, Unsuspend explains that only Sign.net
can lift it.

WHMCS lifts on its own only the suspension it made. Before WHMCS's automatic unsuspension, for
example once the client pays an overdue invoice, the plugin reads the portal from Sign.net, and it
lifts the suspension only if it is the one WHMCS made. A portal that is no longer suspended at all
is left as it is. A suspension made in your Sign.net console, whether before WHMCS suspended the
service or since, in place of WHMCS's own, is left in place, and the unsuspension fails with a
message saying so; so is one Sign.net made, with a message saying that only Sign.net can lift it.
The dashboard lists a suspended service whose portal holds such a suspension as *Suspended outside
WHMCS*. To lift one made in your console, lift it there, or run **Unsuspend** on the service page. Only
that page's Unsuspend counts as your decision: the one WHMCS runs after a payment, even one you record
yourself, and one retried from WHMCS's module queue leave the suspension in place. Only Sign.net can
lift one it made.

### Terminating

Deleting a portal is permanent: Sign.net never brings one back. So **Terminate** follows the product's
*Automated termination* setting, whoever runs it. WHMCS's module queue reruns failed terminations, and WHMCS
does not tell the plugin that apart from a Terminate you chose to run.

WHMCS runs Terminate from an order too: **Cancel Order**, **Cancel & Refund** and **Set as Fraud** run it for
every active service in the order. So with the setting on *Always* they delete the order's portals, and with
the others they leave them as they are, unless the client asked to cancel. Choosing another status in the
order's own status list runs no command at all.

If a product ends its services by itself, with WHMCS's **Auto Terminate/Fixed Term** setting, set *Automated
termination* to *Always* there. The clients of such a product never ask to cancel, so the default refuses the
deletion, and the portal stays live and billed to you.

A Terminate the setting does not allow changes nothing, and answers with a message that starts “Not
deleted:”. The service page and the dashboard repeat it, and WHMCS's module queue lists the failed Terminate.
Retrying it there, **Retry All** included, is refused again. The portal's people can still sign in until you
suspend the service.

- **To delete the portal**, click **Allow deletion** on the service page, then run **Terminate** within an
  hour. During that hour any Terminate of that service deletes the portal, the cron's too. The service page and
  the dashboard say how much of it is left.
- **To keep it**, click **Mark Resolved** in the module queue, then **Apply plan** on the service page, which
  takes the refusal off the dashboard. So does unsuspending the service. If an invoice for it is still unpaid,
  WHMCS's cron may run Terminate again the next day; **Override Auto-Suspend** on the service page holds that off
  until the date you enter.

### A portal deleted outside WHMCS

Someone can delete a portal in your Sign.net console, and Sign.net never brings one back. Once Sign.net
says a portal is deleted, the service page shows *Deleted* and the plugin stops asking about it. The
dashboard lists such a service while WHMCS still shows it *Active* or *Suspended*, because its client is
still being billed. Run **Create** to give the service a new portal, or **Terminate** to end it.

A new portal can have the old one's address only if that address's domain was never connected.
Otherwise change the service's portal address first.

### When something fails

- **A change of plan**: if Sign.net refuses part of it, the plugin puts back what the portal had, where it
  can, and the message says how the portal was left. Once what it names is settled, click **Apply plan**.
  The dashboard lists the portal until the plan is applied.
- **"Completed in WHMCS, live in Sign.net"** on the dashboard: WHMCS sets a service *Completed* once it has
  been invoiced as often as the product's *Recurring Cycles Limit* says. It invoices the client no more, but the
  portal stays live and you are still billed for its package. To go on billing it, set that limit to 0, then the
  service back to *Active*. Or delete the portal, as [Terminating](#terminating) says. To avoid it, leave the
  limit at 0 on products that sell portals.
- **A package changed in your Sign.net console**: the dashboard lists each *Active* or *Suspended* service
  whose portal holds no package there, or another than its product sells. **Apply plan** gives the portal what
  the service sells. It compares packages only: the service page shows a portal's add-ons.
- **“Portal address never connected”** on the dashboard: more than three days after the portal was made,
  Sign.net still has no record of its address pointing to it. Open the service, which makes Sign.net check
  the address again. If the page lists DNS records, the client still has to add them, and nobody can open
  the portal until then. If its domain reads *Live*, the address works, and the dashboard stops listing it.
- **Module log**: with module debug logging on (**System Logs → Module Log**), every call to
  Sign.net is logged, with the key and tokens masked. A failure's message ends with “(request <id>)”,
  and the same id marks that call in the module log.
- **“Sign.net says: "…"”**: where the plugin has no better words for a refusal, its message quotes
  Sign.net's. They may name a field as Sign.net's API does, such as `items.0.includedQty`.
- **Activity log**: customers read only that something failed, and the activity log says why. They may read
  [your own words](#8-your-customers-language-optional) in place of the English below. For
  “We could not load your portal's details right now. Please try again later.” on their service page,
  look for an entry that starts “Sign.net: the client area could not show the portal of service
  #<id>:”, written at most once an hour for each service. For “We could not check your portal's
  address right now. Please try again later.”, after **Check again**, look for one that starts
  “Sign.net: "Check again" on service #<id> failed:”.
- **A customer's People page, or Colours and logos page**: when it cannot be loaded, the activity log says why in an
  entry that starts “Sign.net: the client area's People page could not show the portal of service #<id>:”, or names
  the other page. For “We could not finish that right now. Check what is shown below before you try again.”, look for
  one that starts “Sign.net: a change the customer made to the portal of service #<id> failed:”.
- **Retrying Create is always safe.** If Sign.net's answer was lost, the next run looks for the
  portal before trying again, so it never makes a second one. It links a portal only if it fits the
  lost call: on the address the call asked for, created since the call, and owned by the email
  address the call gave (the client's at the time, even if it has changed since). A portal with no
  owner yet fits only on a later run than the call's, because right after the call it may be another
  order's, whose owner is still to come. That run then makes the client its owner, so that somebody
  can sign in to it. No portal fits while another service of this WHMCS has a call in doubt for the
  same address. Any other portal on that address is reported as already in use; if it is yours, link
  it with **Link existing portal**. Leave the portal address as it is until that run. A run on a
  changed address still looks at the old one first: it links the portal the call made there rather
  than make a second, and it keeps the new address waiting while the call may still be running (ten
  minutes after it was sent), or while a portal created on the old address since the call might be
  the call's. The message then says how to go on.
- **Terminating after a lost answer** looks for the portal first too. If Sign.net made none, Terminate
  succeeds and nothing is left behind. If it made one, the service is linked to it, and Terminate goes on
  as for any other portal: the product's *Automated termination* setting decides. While the call may still
  be running, Terminate says when to run it again. Do not run **Create** for an order you are ending: with
  no portal there, it would make one. If you delete the WHMCS service instead, the dashboard lists its
  address for as long as Sign.net may have a portal on it that no service manages.
- **"Another command on this service is still running…"**: the plugin runs the commands on one service
  one after the other. This one waited five seconds for the one before it, then gave up, and has
  changed nothing. Run it again in a minute.
- **"…was made for a WHMCS service since deleted…"**: WHMCS gave this service the id of a deleted
  service whose portal is still live. MySQL 5.7 and MariaDB before 10.2.4 can reuse the newest id
  after a restart, and a database import can too. The plugin knows each service by the WHMCS order it
  came from, and one without an order, such as a database import may add, by its registration date. So
  it leaves that portal alone and refuses every action on the service until you click
  **Unlink (keeps the portal)**; Create then gives the service a portal of its own. Unlinking leaves
  the old portal live, with no service. So [import it](#portals-you-already-have) next, link it to the
  service it belongs to with **Link existing portal**, or delete it in your Sign.net console, with
  **Deprovision** on its Accounts list. A service without an order
  also gets this message when you change its registration date while its *Username* does not hold its
  portal's tenant id. Put the tenant id there and save, and the service manages its portal again.
- **"Not deleted: …"**, though the client asked to cancel: a request counts only if it was made on or after
  the service's registration date, and after the day the service's last portal was deleted. WHMCS keeps old
  requests, which may be about a deleted service with the same id, or about the portal the service had
  before. Correct the registration date if it is wrong, or click **Allow deletion**, then run **Terminate**.
  WHMCS may not take another request while an old one is there: its API does not. To let the client ask again,
  void the old one with its **X** under **Clients → Cancellation Requests**.
- **"The Sign.net API key lacks a scope this needs…"**: create a key with all three scopes and paste it into the
  server's Password field.
- **"The Sign.net API key may only be used from certain addresses…"**: the key is limited to a list of
  addresses, and Sign.net saw your WHMCS server call from another. Use a key without a list, or add that address
  to the key's list. A hosting provider may send your server's calls from an address other than your website's;
  they can tell you which.
- **Token minting is paused**: Sign.net refused the key, so the plugin waits five minutes before asking
  about that key at that address again. Correct the key or the hostname and run **Test Connection**,
  which tries a corrected one straight away. A key refused because of your server's address is paused for
  five minutes too.
- **"Sign.net limits how often one IP address may ask for access tokens…"**: Sign.net allows five such
  requests per fifteen minutes from one address, whichever keys they are for, so another key does not help.
  Wait until the time the message gives. The plugin shares one token per key across WHMCS and renews it
  about hourly, so look for a server record whose key Sign.net keeps refusing, or for another WHMCS behind the
  same address.

## Upgrading

If you have limited WHMCS's database user, as WHMCS suggests for daily use, give it back the `ALTER`, `CREATE`
and `INDEX` privileges first. Without them the plugin cannot update its tables, and every Sign.net command fails
with a database error until it can. Take them away again once the addon's Dashboard opens.

Copy both of the new release's module folders over the old ones, one right after the other: while only one of them
is new, the plugin's hooks fail and write errors to the activity log. WHMCS runs the addon's upgrade when its
version changes, which adds any new tables or columns and never removes any. It also records the
WHMCS order each existing link's service came from, so that a newer service WHMCS gives a deleted
service's id never takes over its portal, and encodes the names of add-on options that earlier
versions stored plain, the way WHMCS stores text, so the order form shows them as typed. A service
without an order is known by its registration date instead, which the plugin records the next time
the service is opened, or a command is run on it.

Your customers see what they saw before. Usage, people, and colours and logos are off on every product until you
turn them on in [the product's Module Settings](#the-products-module-settings), and nobody is charged for extra use
until you also turn on a metric and give it a price.

Your override files stay as they are, and a text that is new shows in English until you translate it. If you copied one
of the plugin's templates into your theme, the copy keeps its own English words. To translate those, copy the new
template instead, and make your changes in it again.

Whoever may open the addon can now also manage the people, colours and logos of every portal. If their role has WHMCS's
permission *Add New Order*, they can also import a portal for any client, who then controls it. Check which admin roles
have access to the addon, in its **Configure**.

Earlier versions did not record when WHMCS's own suspension of a portal began, which is how the
plugin now tells it from a suspension made outside WHMCS. So the first time the plugin reads such a
portal from Sign.net, it takes the portal's suspension as WHMCS's only if it carries the reason
WHMCS recorded for suspending the service; otherwise the suspension was made outside WHMCS, and
WHMCS no longer lifts it on its own.

Nor did they record when a portal was deleted, and WHMCS keeps a cancellation request it has acted on. If the
portal of a service was deleted because its client cancelled, and the service got a new portal before you upgraded,
void the old request with its **X** under **Clients → Cancellation Requests**. While it is there, **Terminate** takes
it for a request to delete the new portal, and an overdue invoice is enough for WHMCS to run Terminate.

Earlier versions did not keep the name and owner of a portal you linked with **Link existing portal**, so the
client area shows none. Click **Unlink (keeps the portal)** on that service, then **Link existing portal**, to
fill them in. Do not do this while the service is suspended: the plugin would then take the suspension as one made
outside WHMCS, and WHMCS would not lift it when the client pays.

A service you unlinked with an earlier version still has that portal's tenant id in its *Username*. Empty it
before you link the service to another portal, or charge for extra use: otherwise WHMCS may bill what that portal
uses to this service too.

The upgrade never changes the *Sign.net Portal Welcome* email, because you may have edited it. The one earlier
versions installed names Sign.net, which your customers may not know, and says that an expired link "can be resent
from this service", which only you can do. To take the new wording, open **System Settings → Email Templates →
Sign.net Portal Welcome**, set its subject to "Your portal has been set up", take "Sign.net" out of its first line,
and replace two paragraphs:

- the one that starts "We are still connecting", with:

  > The portal does not open yet. It opens once the DNS records for {$signnet_portal_host} are in place and have
  > been confirmed.

- the one that starts "Sign.net has emailed", with:

  > {$signnet_owner_email}, the portal's owner, is sent a separate email with a link to set a password: look for one
  > from {$signnet_portal_name}. The link opens once the DNS records are in place, and works for 24 hours after it
  > was sent. If it has expired, or stops working, open the portal's sign-in page and ask for a new password there,
  > or contact us.

## Removing the plugin

Removing the plugin deletes nothing in Sign.net. Your customers' portals stay live and you are still
billed for them, but WHMCS can no longer suspend or delete them. So first delete the portals that should go, as
[Terminating](#terminating) says, and look after the others in your Sign.net console.

1. Retire the products that use the *Sign.net Private Label* module: tick **Retired** on each one's **Details**
   tab, so nobody orders one any more.
2. Back up WHMCS's files and database.
3. **System Settings → Addon Modules → Sign.net Reseller → Deactivate.** Do this before you delete any
   file.
4. Delete both folders, `modules/addons/signnet_reseller/` and `modules/servers/signnet/`.
5. Revoke the server's API key in your Sign.net console (**API → Keys**), unless something else uses it.

The plugin's tables stay in WHMCS's database: `mod_signnet_services`, which says which portal each
service has, `mod_signnet_usage`, with what each has used, `mod_signnet_tokens` and
`mod_signnet_cache`. So if you install the plugin again, your services still have their portals.
Your products, the server and the "Sign.net Portal Welcome" email template stay too, until you
delete them in WHMCS.

## WHMCS and PHP versions

The plugin runs on WHMCS 8.13 (PHP 8.1 to 8.3), 9.0 (PHP 8.2 or 8.3) and 9.1 (PHP 8.2 to 8.4). Its
templates use only Smarty features that both WHMCS 8's Smarty 3 and WHMCS 9's Smarty 4 support.
