# Testing Sign.net Reseller for WHMCS

This is the plugin's manual test run. Section 1 sets up a test environment. Section 2 goes through every
feature in the order you meet it, saying what you should see at each step.

The automated tests (see [Development](../README.md#development)) run with WHMCS faked, so they cannot show
that the plugin works inside a real WHMCS. This run can. It also checks the WHMCS behaviours the plugin had to
assume: [What this run proves](#what-this-run-proves) lists them.

Run it on WHMCS 9.1 first, the version WHMCS recommends. Then repeat the critical cases on WHMCS 8.13, the oldest
the plugin supports ([WHMCS 8.13](#on-whmcs-813)).

## Before you start

- **Test on Sign.net staging, never production.** Sign.net has no sandbox: every portal this run creates is
  real. A key made in the staging console starts `snk_test_` and works only on staging; production's keys start
  `snk_live_`.
- **Give every portal a new address.** Deleting a portal frees its address only when the domain was never
  connected, so each case below uses a new one, except those that test this (G3, G4, G5, G11, G16 and J7).
- **Package and add-on codes are permanent too**, and a reseller can hold 100 of each, archived ones
  included. Start this run's codes with its run number (`QA1-…`, and `QA2-…` next time). Use a reseller that
  exists only for testing.
- **Sign.net allows five token requests per IP address every 15 minutes.** The plugin keeps one token per
  key and renews it about hourly, so A2 to A4, which try three keys, use three of the five. If a message says
  “Sign.net is rate limiting these requests; try again in <n> seconds.”, “Sign.net limits how often one IP address
  may ask for access tokens, …” or “Token minting for this Sign.net API key is paused until …” where the case does
  not expect it, wait that long. A3 expects the last, and A7 the other two.
- **Deleting a portal takes two steps.** The test products delete a portal only after a cancellation request. So
  where a case says to terminate a service, click “Allow deletion” on it first, then run “Terminate” within an
  hour. G1, G6, G7, G10, G13, G15, G16 and J5 test what happens without it.
- **The service page's Sign.net fields can be up to a minute old.** While Sign.net is rate limiting, failing or
  out of reach, they wait a minute before asking again, or longer when Sign.net asks. After changing something
  outside WHMCS, click “Refresh from Sign.net”.
- **Every case has an id and a priority:**
  - **critical** cases are the smoke test;
  - **high** cases cover the rest of the plugin's main job;
  - **normal** cases cover limits and edge cases.
- **On-screen text is quoted exactly**, in curly quotes (“Test Connection”), so you can search the page for
  it.
  - `<id>`, `<date>` and similar stand for values that vary.
  - A module command's answer shows at the top of the service page.
  - When the plugin passes on a failed call, the message ends with “(request <id>)”, and the module log names
    the same call with the same id. The few messages that explain a refusal in their own words (F1, D3, G4)
    carry no id.

## 1. Set up the test environment

### What you need

| | |
|---|---|
| **WHMCS 9.1** | A licensed install you may test on. It needs PHP 8.2, 8.3 or 8.4 with the `curl` and `json` extensions, HTTPS access to the Sign.net staging API, and a working cron. |
| **WHMCS 8.13** | A second install on PHP 8.1, 8.2 or 8.3, for [WHMCS 8.13](#on-whmcs-813). If one of the two can run on MariaDB and the other on MySQL, both databases are covered. |
| **A test reseller on Sign.net staging** | Ask Sign.net for one, set up as [On Sign.net staging](#on-signnet-staging) says. Ask too for the staging API host, and for staging's own domain (production's is `sign.net`), which C14 needs. You use its reseller console and the portals this run creates. |
| **A domain you control** | For the test portals' addresses. Each run adds two DNS records, in C8 and J1, and a third if you do C13. This guide writes `example.com`: use your own domain instead. |
| **Two mailboxes** | One for the test reseller's console owner. One for the WHMCS test client, who owns every test portal and so gets Sign.net's set-password emails. |

### Test data

Use these values, so the messages you see match this guide.

| What | Values |
|---|---|
| Your own packages | `QA1-START` “QA Starter”: Monthly, base price 19.00, Documents 100, Seats 5, Templates 3.<br>`QA1-PRO` “QA Pro”: Monthly, base price 49.00, Documents 500, Seats 20, Templates 10, Notarisations 20.<br>`QA1-YEAR` “QA Yearly”: Annually, base price 190.00, Documents 100, Seats 5 (B13).<br>`QA1-MINI` “QA Mini”: Monthly, base price 9.00, Documents 2, Seats 2, Templates 1 (J1). |
| Add-ons | `QA1-SEATS` “5 extra seats”: Monthly, 5.00 per unit, grants Seats 5.<br>`QA1-TAGS`, named `<i>QA</i> & "tags" &amp;`: Monthly, 1.00 per unit, grants Seats 1 (B10).<br>`QA1.DOT` “QA dot”: Monthly, 1.00 per unit, grants Seats 1 (B11).<br>`QA1-ONCE` “QA once”: One time, 20.00 per unit, grants Documents 50 (B14). |
| Portal addresses | `p01.qa1-dns.example.com` for the first portal (C2). Then `p02.qa1.example.com` to `p24.qa1.example.com`, as each case says, `late.qa1-dns.example.com` in C13, and `p25.qa1-dns.example.com` (J1), p26 (J5), p27 (K8), p28 (L3), p29 (L4), p30 (M1), p31 and p32 (M2), p33 to p37 (F9 to F14), and p38 (G17). Only p01 and p25 need DNS; from its fourth day the Dashboard lists an active portal without it (C13). |

### On Sign.net staging

1. **Ask Sign.net for a test reseller.** It should exist only for testing, and have:
   - a Sign.net plan billed Monthly that includes Documents 2000, Seats 100, Templates 50 and Notarisations 100;
   - the primary host `reseller.qa1.example.com`, which needs no DNS for this run;
   - the first mailbox as its owner. Sign.net emails it a link that sets the owner's password on the reseller
     console.
2. **Create the API keys.** Open the reseller console and sign in as the owner. After the password it asks for the
   code it has just emailed to the first mailbox, or for a passkey once the owner has one. Click “Keys” under “API” in
   the sidebar. The page is headed “API Keys”.
   - **The full key**: “Read (list private labels, usage)” is already ticked. Also tick “Provision
     (create/manage private labels)” and “Packages (author your catalogue, assign it to a label)”, then click
     “Create key”. Copy the key shown under “Your new secret — copy it now, it will not be shown again:”. It
     starts `snk_test_`.
   - **The read-only key**: untick “Provision (create/manage private labels)” and “Packages (author your
     catalogue, assign it to a label)”, so only “Read (list private labels, usage)” is ticked, and click
     “Create key” again. A4 uses this key.
3. On the console's Dashboard, note the card with your plan's quota: “Package quota”, or “Your sign.net plan” on
   newer versions of the console. B1 compares WHMCS's figures with it.

### In WHMCS

1. **Create a test client** (Clients → Add New Client) with a first name, a last name and the second
   mailbox's address.
2. **Create a product group** (System Settings → Products/Services → Create a New Group), for example
   *Sign.net portals*.
3. **Activate a payment gateway you can mark paid by hand**, such as Bank Transfer, so you can pay test
   orders from the admin area.
4. **Let clients cancel**, for the cases in G: tick “Show Cancellation Link” (System Settings → General Settings →
   Other) and “Cancellation Requests” (System Settings → Automation Settings).
5. **Turn on module debug logging** (System Logs → Module Log → Enable Debug Logging). I1 reads the log.

## 2. The test run

### A. Install and connect

**A1 · critical · Activate the addon**

1. Copy `modules/servers/signnet/` and `modules/addons/signnet_reseller/` into the WHMCS root, keeping their
   paths.
2. Go to System Settings → Addon Modules → Sign.net Reseller → Activate.
3. Click Configure, give your admin role access, and save.
4. Open Addons → Sign.net Reseller.

- [ ] Activating shows “Sign.net Reseller is active. Add your Sign.net account as a server (System Settings >
  Servers, module Sign.net Private Label, the API host as Hostname and your snk_ key as Password), then open
  Addons > Sign.net Reseller.”
- [ ] System Settings → Email Templates lists “Sign.net Portal Welcome” among the product emails, with the
  subject “Your portal has been set up”.
- [ ] The addon shows the tabs “Dashboard”, “Packages”, “Add-ons” and “Portals”. Because no server exists yet, it says
  “Add a Sign.net server first (System Settings > Servers), with the API host as Hostname and the snk_ key as
  Password.”

**A2 · critical · Add the server and test the connection**

1. Go to System Settings → Servers → Add New Server. Fill it in as [INSTALL.md §3](INSTALL.md#3-add-the-signnet-server) says:
   - Hostname: the staging API host.
   - Module: “Sign.net Private Label”.
   - Password: the full key.
   - Secure: ticked.
2. Click “Test Connection”, then save.
3. Create a server group containing this server (System Settings → Servers → Create New Group).

- [ ] Test Connection succeeds.
- [ ] Addons → Sign.net Reseller now opens its Dashboard.

**A3 · high · A refused key**

1. In the server's Password field, change the key's last character to a different letter or digit, and click
   “Test Connection”.
2. Click “Test Connection” again.
3. Replace the whole key with `hello` and test again.
4. Put the full key back, test again, and save.
5. Untick “Secure” and click “Test Connection”. Then tick it again, test, and save.

- [ ] Step 1 says “Sign.net refused the API key. Check that the server's Password field holds a current snk_
  key. (request <id>)”
- [ ] Step 2 says “Token minting for this Sign.net API key is paused until <date> <time> UTC because the key was
  refused (invalid_client). A corrected key or hostname is tried straight away.”, and the module log has no
  new “POST /api/v1/auth/token” entry for it.
- [ ] Step 3 says “The Sign.net API key is malformed: expected "snk_live_" or "snk_test_", a 32-character key
  id and the secret, as shown when the key was created.”
- [ ] Step 4 succeeds. A refused key pauses only its own token minting, so the full key is not held up.
- [ ] Step 5 first says “Sign.net's API is reached over https: tick the server's Secure setting, and enter its
  Hostname without http://.”, then succeeds once Secure is ticked again.

**A4 · high · A key without every scope**

1. Put the read-only key in the Password field, click “Test Connection”, and save. The addon's pages use the
   saved key, not what the form holds.
2. Open Addons → Sign.net Reseller.
3. Put the full key back, test it, and save. Every later case needs it.

- [ ] Test Connection says “The API key lacks reseller:provision, reseller:packages. Create a key with
  reseller:read, reseller:provision and reseller:packages.”
- [ ] Under “API key”, the Dashboard marks `reseller:provision` and `reseller:packages` “Missing”, and says
  “The key lacks reseller:provision, reseller:packages. Create a key with all three scopes in your Sign.net
  console and put it in the server's Password field.”

**A5 · normal · Portal defaults**

1. Go to System Settings → Addon Modules → Sign.net Reseller → Configure. Set “Primary colour” to `blue` and
   save, then open the addon's Dashboard.
2. Set “Primary colour” to `#0b6e4f`, save, and open the Dashboard again. Leave the colour set: C9 checks
   that the first portal uses it.

- [ ] After step 1, “Needs attention” lists “Addon setting "Primary colour" is not valid”, with “It must be a
  colour (#rrggbb). It is ignored until it is fixed under System Settings > Addon Modules.”
- [ ] After step 2, the entry is gone.
- [ ] Configure lists “Sign.net server”, “Portal support URL”, “Portal website URL”, six colours, “New portals'
  logos”, “Logo upload address” and “Low allowance warning (%)”. It has no switches for a portal's features.
- [ ] “Portal support URL” says “Left blank, they link to Sign.net's help centre or show no help link.”, and
  “Portal website URL” says “Left blank, the emails link to the portal's own address.”

**A6 · high · Upgrading from an earlier version**

Only on a WHMCS where version 1.1.0 or 1.0 of the plugin was installed and linked to at least one portal. Version
1.0 calls the API Sign.net has retired, so on staging its calls now fail.

1. Open a linked service's page as its client, and take a screenshot.
2. Without deactivating the addon, copy this version's `modules/servers/signnet/` and
   `modules/addons/signnet_reseller/` over the old ones, and run WHMCS's cron.
3. Open Addons → Sign.net Reseller.
4. Open the linked service, and click “Refresh from Sign.net”. Open its page as the client again.

- [ ] The activity log has no new line that starts with “Sign.net”.
- [ ] The Dashboard opens and shows “Plan and allowance”.
- [ ] The service still shows its portal, with its status read from Sign.net. Its product's Module Settings tab
  shows the choices it had, and the new “Usage”, “People on the portal” and “Colours and logos” on “Not shown to
  customers”.
- [ ] The client's page shows the same portal and address as in the screenshot, and no more than before.
- [ ] In the module log, the first call after a new token is “GET /console/dashboard [<id>]”, and the calls
  after it name paths under “/console/<your reseller's host>/reseller/”. No entry after the upgrade names
  “/api/v1/reseller/”.

**A7 · normal · Too many token requests**

Sign.net gives this WHMCS no new token for up to 15 minutes after this. Do it when the full key's own token is
fresh, soon after A2 or after a call that logged “POST /api/v1/auth/token”: a token lasts an hour, so the other
cases can go on meanwhile.

1. In the server's Password field, change the key's last character to a different letter or digit, and click
   “Test Connection”. Do it again, with another character each time, until the message is no longer that Sign.net
   refused the API key. The sixth click at the latest says so.
2. Change the last character once more, and click “Test Connection”.
3. Put the full key back, test, and save.

- [ ] Step 1 ends with “Sign.net is rate limiting these requests; try again in <n> seconds. (request <id>)”.
- [ ] Step 2 says “Sign.net limits how often one IP address may ask for access tokens, whichever API keys they are
  for, and this server's has reached that limit. Try again after <date> <time> UTC.”, a time <n> seconds after
  step 1, and the module log has no new “POST /api/v1/auth/token” entry for it.
- [ ] Step 3 succeeds: the full key's own token still works.

### B. Packages and add-ons

**B1 · critical · The dashboard**

Open Addons → Sign.net Reseller → Dashboard.

- [ ] “Plan and allowance” shows “Plan: <your plan's name> (Monthly). This cycle began on <date> (UTC).” The
  date is less than a month ago.
- [ ] A table lists Documents, Seats, Templates and Notarisations under “Included”, “Allocated now”, “Used
  outside packages”, “Remaining”, “Used” and “Past the allowance”.
  The figures match the quota card on the console, which calls Documents “Documents sent”. “Used outside
  packages” is the card's “Also taken from your allowance” figures added together, or 0 where it shows none.
- [ ] “Past the allowance” reads “Billed in bundles of <n>”, or “Not billed; Sign.net may refuse it”, as your
  plan has it for each item.
- [ ] Below the table, three notes start “Remaining is what you can still promise to portals now.”, “Used
  outside packages is what your own team used” and “Used counts documents and notarisations since the cycle
  began.”
- [ ] “Points and credit” lists the same four items, each with its “Units left”, “Points left” and “Points for
  one”. Documents and Notarisations also have a figure under “Carried from earlier cycles”; the other two have a
  dash. The figures match your own pool on the console's Points page.
- [ ] “Portals that may need more” says “No portal is running low on what its package gives.”
- [ ] “API key” shows “Environment: Test”, since a staging key starts `snk_test_`, and all three scopes read
  “Granted”.
- [ ] “Needs attention” says “Nothing needs your attention.”

**B2 · critical · Create packages**

1. Go to Packages → “New package”, and fill in:
   - Code: `qa1-start`, typed in lower case on purpose.
   - Name: “QA Starter”.
   - Your WHMCS currency, and Billing cycle “Monthly”.
   - Base price: `19.00`.
   - Included: Documents 100, Seats 5, Templates 3. Leave Notarisations blank.
2. Click “Create package”.
3. Create `QA1-PRO` the same way, with the values from [Test data](#test-data).

- [ ] Below the items, the form says that documents and notarisations are given “for each cycle of your own
  Sign.net plan, which is billed monthly, whatever billing cycle the package has”. It also says that the
  portal's owner takes one seat, to “expect about one notarisation per document”, and that the overage bundles
  “are a note for yourself”.
- [ ] Each shows “Package QA1-START was created in Sign.net.” (or QA1-PRO).
- [ ] The list shows the codes in upper case, “Monthly”, the base price with its currency, and “Active”.
- [ ] Above the list, “<n> of 100 packages used, <m> of them archived. Archived packages still count, and
  their codes can never be used again.” counts them.
- [ ] Both packages appear on the console's Packages page.

**B3 · high · A code can never be reused**

Create another package with code `QA1-START`.

- [ ] It is refused: “That code is taken by one of your packages or add-ons, archived ones included; a code can
  never be reused. (request <id>)”

**B4 · high · Edit a package**

1. On QA1-START, click “Edit”, change the Description to two lines of text that fill the field (it takes 1,024
   characters), and click “Save changes”.
2. Click “Edit” again, and click “Save changes” without changing anything.
3. Click “Edit” again, set Included Seats to `10000001`, and click “Save changes”. Then click “Cancel”.

- [ ] The edit form says “Code QA1-START, priced in <currency>, billed monthly. These cannot change.”
- [ ] It also says “No portal holds this package now. New quantities only reach portals given the package
  afterwards: a portal that already holds it keeps the ones it was given, from cycle to cycle.”
- [ ] Step 1 says “Package QA1-START was saved.”
- [ ] Step 2 says “Nothing was changed.”
- [ ] Step 3 says “Included seats can be at most 10,000,000.”, and QA1-START still includes 5 seats.

**B5 · normal · Archive and activate**

On QA1-PRO, click “Archive”, then “WHMCS product”. Go back to packages and click “Activate”.

- [ ] Archiving says “The package is archived. It still counts towards your 100, and its code stays taken.”
  The status reads “Archived”.
- [ ] “WHMCS product” offers no form, and says “Package QA1-PRO is archived in Sign.net, so orders for a product
  selling it would fail. Activate it to sell it in WHMCS.”
- [ ] Activating says “The package is active again.”

**B6 · critical · Create a WHMCS product from a package**

1. On QA1-START, click “WHMCS product”. The page is headed “Sell QA Starter (QA1-START) in WHMCS”, with “On the
   product's Upgrades tab, offer only products with larger packages. …” under it.
2. Under “Create a product”, set:
   - Product group: yours.
   - Product name: keep “QA Starter”.
   - Server group: the group from A2.
   - “Orders that would go over your Sign.net allowance”: “Hold them for approval”.
   - “Automated termination”: “Only after the client asks to cancel”.
3. Click “Create product”, then “Open the product”.

- [ ] It says “WHMCS product #<id> was created to sell package QA1-START.”
- [ ] Module Settings shows the module “Sign.net Private Label” with these settings:
  - “Sign.net package” lists your active packages, such as “QA Starter (QA1-START)”, and QA Starter is
    selected.
  - “Orders over the allowance” reads “Hold for approval”.
  - “Automated termination” reads “Only after a cancellation request”.
  - “Usage”, “People on the portal” and “Colours and logos” each read “Not shown to customers”, as the form in
    step 2 offered them.
- [ ] Pricing offers only Monthly, at 19.00, with no setup fee. Every other cycle is disabled.
- [ ] Custom Fields lists:
  - “Portal address”: required, shown on the order form, described “Where your portal will live, e.g.
    sign.example.com”.
  - “Portal name”: optional.
- [ ] The welcome email is “Sign.net Portal Welcome”, and the product is set up automatically when payment is
  received.

**B7 · high · Link an existing product**

1. Create two products by hand in your product group: “QA Pro”, with no module and a Monthly price of 49.00, and
   “QA Other”, with the module “Auto Release”.
2. On QA1-PRO, click “WHMCS product”. Under “Or link an existing product”, choose “QA Pro (#<id>)” and
   click “Link product”.
3. Open the product. Set its server group to the one from A2 (linking leaves this alone), and save.
4. Delete QA Other.

- [ ] The list in step 2 offers QA Starter and QA Pro, but not QA Other.
- [ ] It says “WHMCS product #<id> now sells package QA1-PRO through Sign.net.”
- [ ] The product now uses “Sign.net Private Label” with “QA Pro (QA1-PRO)” selected. It has gained the
  “Portal address” and “Portal name” fields, and its price is unchanged.

**B8 · critical · Create an add-on**

1. Go to Add-ons → “New add-on”, and fill in:
   - Code: `qa1-seats`.
   - Name: “5 extra seats”.
   - Billing cycle: “Monthly”.
   - Price per unit: `5.00`.
   - Granted per unit: Seats 5.
2. Click “Create add-on”.

- [ ] Under “Billing cycle”, the form says “It cannot be changed later. WHMCS can sell a one-time add-on only on
  one-time products, and any other only on recurring ones.”
- [ ] Below the items, the form says that documents and notarisations are given “for each cycle of your own
  Sign.net plan, which is billed monthly, whatever billing cycle the add-on has”.
- [ ] It says “Add-on QA1-SEATS was created in Sign.net.”, and the list shows “5.00 <currency>” and
  “Active”.

**B9 · critical · Sell the add-on as a configurable option**

1. On QA1-SEATS, click “Configurable option”.
2. Set “Maximum quantity” to 10, tick both QA Starter and QA Pro under “Offer it on”, and click “Create
   configurable option”.
3. Click “Open the option group”.
4. Back on the addon, click “Configurable option” on QA1-SEATS again.

- [ ] Under “Maximum quantity”, the form says “The most units one order can take: 1 or more, because WHMCS reads
  a maximum of 0 as no limit. Customers can always choose 0. To stop selling the add-on, untick every product
  under "Offer it on" or, if customers already have it, hide the option in its option group.”
- [ ] Before you save, the page says “Creates the option group "Sign.net add-on: 5 extra seats" with a Quantity
  option named "addon_QA1-SEATS|5 extra seats", priced at 5.00 <currency> per unit, monthly, and the same per
  month on products billed on other cycles.”
- [ ] Saving says “The configurable option is saved in group "Sign.net add-on: 5 extra seats" and offered on 2
  product(s).”
- [ ] In WHMCS, the group is assigned to both products. Its option “addon_QA1-SEATS|5 extra seats” has these
  settings:
  - type Quantity;
  - maximum 10;
  - price 5.00 monthly, 15.00 quarterly, 30.00 semi-annually, 60.00 annually, 120.00 biennially and 180.00
    triennially, with no setup fees.
- [ ] Opening the page again says “This add-on is sold through option group "Sign.net add-on: 5 extra seats".”,
  and its button reads “Save”.

**B10 · high · An add-on's name shows as typed**

1. Go to Add-ons → “New add-on”, and create `qa1-tags` with the values from [Test data](#test-data), typing
   its name exactly as `<i>QA</i> & "tags" &amp;`. The `&amp;` at the end is typed literally, on purpose, as in
   C2.
2. Click “Configurable option” on QA1-TAGS. Set “Maximum quantity” to 5, tick QA Starter, and click “Create
   configurable option”. Then click “Open the option group”.
3. As the test client, open the store and add QA Starter with Portal address `p08.qa1.example.com` and the
   QA1-TAGS option set to 1. Look at the option, the order summary beside it, and the cart. Then empty the
   cart.
4. Back on the addon, click “Configurable option” on QA1-TAGS, untick QA Starter, and click “Save”.
5. As the test client, add QA Starter to the cart again, then empty the cart.

- [ ] Step 2 says “The configurable option is saved in group "Sign.net add-on:
  `<i>QA</i> & "tags" &amp;`" and offered on 1 product(s).”
- [ ] The option group is named “Sign.net add-on: `<i>QA</i> & "tags" &amp;`”, and its option
  `addon_QA1-TAGS|<i>QA</i> & "tags" &amp;`, both exactly as typed.
- [ ] In step 3, the order form, its summary and the cart show the option as `<i>QA</i> & "tags" &amp;`
  exactly: the tags as plain text, “QA” not in italics, and the typed `&amp;` still `&amp;`.
- [ ] Step 4 says “The configurable option is saved in group "Sign.net add-on:
  `<i>QA</i> & "tags" &amp;`" and offered on 0 product(s).”
- [ ] In step 5, QA Starter no longer offers the option.

**B11 · normal · An add-on code the module cannot read**

1. Create the add-on `qa1.dot` with the values from [Test data](#test-data).
2. Click “Configurable option” on QA1.DOT, tick QA Starter, and click “Create configurable option”.

- [ ] Step 1 says “Add-on QA1.DOT was created in Sign.net.”
- [ ] Step 2 is refused: “Add-on QA1.DOT cannot be sold as a configurable option: the module only reads codes
  made of the letters A to Z, digits, hyphens and underscores. Create an add-on with such a code to sell it in
  WHMCS.”
- [ ] WHMCS has no option group named “Sign.net add-on: QA dot”.

**B12 · normal · A maximum of 0 is refused**

On QA1-SEATS, click “Configurable option”, set “Maximum quantity” to 0, and click “Save”.

- [ ] The browser asks for a value of 1 or more, and nothing is saved. If your browser lets the form through, the
  page says “Maximum quantity must be a whole number, 1 or more.”
- [ ] In WHMCS, the option `addon_QA1-SEATS|5 extra seats` still has maximum 10.

**B13 · high · A package billed on another cycle than your plan**

1. Go to Packages → “New package”, and create `QA1-YEAR` with the values from [Test data](#test-data).
2. Click “Edit” on QA1-YEAR, then “Cancel”. Do the same on QA1-START.

- [ ] Step 1 says “Package QA1-YEAR was created in Sign.net.” and, as a warning, “This package is billed
  annually, but your own Sign.net plan is billed monthly. A portal gets the package's documents and notarisations
  once for each cycle of your plan, so set how many it should have for that whole cycle.”
- [ ] QA1-YEAR's edit form shows the same warning, and QA1-START's shows none.

**B14 · high · A one-time add-on is offered on one-time products only**

1. Create the add-on `QA1-ONCE` with the values from [Test data](#test-data).
2. Click “Configurable option” on QA1-ONCE.
3. In WHMCS, create a hidden product named “QA Lifetime” with the module “Sign.net Private Label”, Payment Type
   “One Time” and a price of 1.00. Click “Configurable option” on QA1-ONCE again, then on QA1-SEATS.
4. In WHMCS, change QA Lifetime's Payment Type to “Recurring”, with a monthly price of 1.00. Click
   “Configurable option” on QA1-SEATS, tick QA Lifetime as well, and click “Save”. Then change its Payment Type to
   “Free”, and reload the addon's Add-ons page.
5. Delete QA Lifetime.

- [ ] In step 2, the page says “priced at 20.00 <currency> per unit, one time.” Under “Offer it on” it names no
  product: it says “No one-time WHMCS product uses the Sign.net module yet.” and “On a recurring product, WHMCS
  would charge this add-on's price every month, or not at all. To sell it there, create an add-on with a
  recurring billing cycle instead.”
- [ ] In step 3, QA1-ONCE offers “QA Lifetime (#<id>)” and nothing else. QA1-SEATS offers QA Starter and QA Pro
  but not QA Lifetime, and says “On a one-time product, WHMCS would charge this add-on for one month only, and on
  a free one not at all.”
- [ ] In step 4, the Add-ons page says “WHMCS charges add-on QA1-SEATS wrongly on QA Lifetime (#<id>): an add-on
  and its product must both be recurring, or both one-time. Untick it there.”

**B15 · high · An archived add-on is not sold**

1. On the addon's Add-ons page, click “Archive” on QA1-ONCE, then “Configurable option”.
2. Go back to add-ons. Click “Archive” on QA1-SEATS, then “Configurable option”.
3. Go back to add-ons, and click “Activate” on QA1-SEATS.
4. In WHMCS, set the maximum of the option `addon_QA1-SEATS|5 extra seats` to 0 and save. Reload the add-ons page,
   then click “Open its configurable option”, enter 10 and click “Save”.

- [ ] Archiving says “The add-on is archived. It still counts towards your 100, and its code stays taken.”
- [ ] In step 1, “Configurable option” offers no form, and says “Add-on QA1-ONCE is archived in Sign.net, so
  orders for it would fail. Activate it to sell it in WHMCS.”
- [ ] In step 2, archiving also says “Add-on QA1-SEATS is archived in Sign.net, but WHMCS still offers it on QA
  Pro (#<id>), QA Starter (#<id>), and orders for it fail. Activate it, untick every product or, if customers
  already have it, hide the option in its option group.” Step 3 takes this away.
- [ ] In step 2, the form is there, since the option exists already. It says “This add-on is archived in
  Sign.net, so orders for it fail. Activate it, untick every product or, if customers already have it, hide the
  option in its option group.”
- [ ] In step 4, the add-ons page says “One order can take any number of add-on QA1-SEATS: its maximum is 0, which
  WHMCS reads as no limit. Enter a maximum and save.” After saving, it no longer does.

**B16 · high · A product whose package is archived**

1. On the addon's Packages page, click “Archive” on QA1-PRO, and on QA1-YEAR, which no product sells.
2. Click “Open the product” in the warning. On Module Settings, change nothing, and save.
3. On the product's Details tab, tick “Retired” and save. Reload the Packages page.
4. Untick “Retired” and save. On the Packages page, click “Activate” on QA1-PRO.

- [ ] Step 1 says “QA Pro (#<id>) sells package QA1-PRO, which is archived in Sign.net, so orders for it fail.
  Retire the product on its Details tab, choose another package on its Module Settings tab, or activate the
  package.” Nothing is said about QA1-YEAR.
- [ ] In step 2, “Sign.net package” has “QA Pro (QA1-PRO) (archived)” selected, the last in its list, before and
  after you save. QA1-YEAR is not in the list.
- [ ] After step 3, the Packages page no longer warns about QA Pro.
- [ ] After step 4, the setting reads “QA Pro (QA1-PRO)”.

**B17 · high · A currency without a price**

1. In WHMCS, add a second currency under System Settings → Currencies, for example EUR, and a client who pays in it.
2. On the addon's Add-ons page, click “Configurable option” on QA1-SEATS.
3. On its Packages page, click “WHMCS product” on QA1-PRO, and create the product “QA Currency” in your product
   group.
4. As the new client, open the order form of QA Starter, then of QA Currency. Do not order.
5. On the addon, click “Open the option group” in step 2's warning. Open the option there, leave its prices in EUR
   as they are, and save. Reload the Add-ons page. Then enter a price in EUR, save, and reload the page again.
6. Delete QA Currency, the client and the currency.

- [ ] Step 2 says “The option has no price in EUR. Enter it in the option group: Sign.net prices the add-on in
  <currency> only.” The Add-ons page says “WHMCS has no price for add-on QA1-SEATS in EUR. Enter it in the option
  group.”
- [ ] Step 3 says “The product has no price in EUR. Enter it on the Pricing tab: Sign.net prices the package in
  <currency> only.”
- [ ] In step 4, write down what WHMCS charges for each product and for one unit of the option: its documentation
  does not say. Report it if anything is free.
- [ ] In step 5, the Add-ons page still names EUR after the first save. After the second, neither page of the addon
  says that QA1-SEATS has no price.

**B18 · normal · The Dashboard without Sign.net**

1. Replace the server's key with `hello` and save. Open Addons → Sign.net Reseller → Dashboard.
2. Put the full key back, save, and open the Dashboard again.

- [ ] In step 1, “Needs attention” starts with “Portals on the server <its name> were not compared with Sign.net:”
  and A3's message about a malformed key. Below it, it says “Only what WHMCS knows was checked, and none of it
  needs your attention.”
- [ ] In step 2, it says “Nothing needs your attention.” again.

**B19 · normal · What Sign.net says of a refusal**

1. In WHMCS, go to System Settings → Currencies and add a currency with the code `QAXX`, one letter too many on
   purpose. If WHMCS refuses it, skip this case.
2. On the addon, go to Packages → “New package”. Fill in Code `QA1-WORDS`, Name “QA words”, Currency `QAXX`,
   Base price `1.00` and Included Documents 1, and click “Create package”. Then click “Cancel”.
3. Delete the currency from WHMCS.

- [ ] Step 2 is refused: “Sign.net refused the request as invalid. Sign.net says: "Invalid request: Value at key
  "currency": Currency must be a three-letter ISO code, such as SGD." (request <id>)”
- [ ] The form keeps what you typed, and the list has no QA1-WORDS.

### C. The first order

**C1 · high · Checkout checks the portal address and the owner's name**

1. As the test client, open the store and add QA Starter with Portal address `not a host`. Go to checkout
   and complete the order.
2. Empty the cart. Add QA Starter twice, both times with Portal address `p08.qa1.example.com`, and complete
   the order.
3. Empty the cart. Add QA Starter with Portal address `<b>qa1</b>`, and complete the order.
4. Empty the cart.
5. In the admin area, blank the test client's last name and save. As the client, add QA Starter with Portal
   address `p08.qa1.example.com`, and complete the order.
6. Empty the cart, and put the last name back.

- [ ] Step 1 is refused: “QA Starter: 'not a host' is not a valid portal address. Use a hostname such as
  sign.example.com: letters, digits and hyphens, with at least one dot.”
- [ ] Step 2 is refused: “p08.qa1.example.com is in your cart more than once. Each portal needs its own
  address.”
- [ ] Step 3 is refused as step 1 is, with “?” for what no address holds: “QA Starter: '?b?qa1?/b?' is not a
  valid portal address. …”
- [ ] Step 5 is refused: “Your first and last name are both needed to set up your portal. Add them to your
  details, then check out again.” Without a name for its owner, the portal could not be made once the order is
  paid. WHMCS may refuse to save a client without a last name; if it does, note that and skip step 5.

**C2 · critical · Order and pay**

1. As the test client, order QA Starter with these values:
   - Portal address: `https://P01.qa1-dns.example.com/`. The capitals and `https://` are on purpose.
   - Portal name: `Tom & Jerry's "QA" <1> &amp;`. The `&amp;` at the end is typed literally, on purpose: it
     shows whether WHMCS encodes what customers type (C5, C6).
   - 5 extra seats: 1.
2. Complete the order with the manual gateway.
3. In the admin area, open the order's invoice and add the payment. If your WHMCS accepts orders by hand,
   accept the order too. Paying is what sets the service up: that is the path this case tests, and the one that
   sends the welcome email C5 checks.

- [ ] The service is Active. Its Domain is `p01.qa1-dns.example.com`, and its Username is a 32-character
  tenant id.
- [ ] The activity log (System Logs → Activity Log) has “Sign.net: portal p01.qa1-dns.example.com created for
  service #<id>.”

**C3 · critical · The service page**

Open the service in the admin area.

- [ ] “Sign.net portal” links to the address and shows “tenant <id>”.
- [ ] “Portal status” reads “Active”.
- [ ] “Owner” shows the client's name and email address.
- [ ] “Package” reads “QA Starter (QA1-START)”, then “Add-ons: QA1-SEATS × 1”, then an “Allocated:” line that
  names each item, such as “Seats 10”. Notarisations, if listed, read “Notarisations from your allowance”.
- [ ] “Usage” says “Not read yet. WHMCS's cron reads it about once an hour.”, or lists the four items once it has.
- [ ] “Logos” reads “Not uploaded”, then “Sign.net has no record of a logo uploaded for the portal's header or
  sign-in page, so it may show Sign.net's own there.”
- [ ] “Manage the portal” has the buttons “People” and “Colours and logos”.
- [ ] “Portal users” counts the portal's seats. For now that is 1: the owner.
- [ ] “Domain” reads “DNS pending”, with a Type / Name / Value table. The table is usually one CNAME record for
  p01.qa1-dns.example.com, and never holds two CNAMEs for the same name.
- [ ] There is no “Needs attention” row.

**C4 · high · Resending the owner's invite**

Sign.net limits how often it sends a person this email, and may count the one from C2.

1. Click “Resend owner invite” until it is refused. The sixth click at the latest is.
2. Wait as long as the refusal says, then click it once more. Go on with the next cases meanwhile.

- [ ] The refusal reads “Sign.net limits how often a person is sent the set-password email. Try again in <n>
  minutes. (request <id>)”, or “in <n> seconds” when less than two minutes are left.
- [ ] Step 2 succeeds. Each click that does sends the client's mailbox another set-password email.
- [ ] For each of those, the activity log has “Sign.net: set-password email resent to the owner of
  p01.qa1-dns.example.com.”

**C5 · critical · The emails**

Check the test client's mailbox, or the client's Emails tab in WHMCS.

- [ ] WHMCS's “Your portal has been set up” names the portal `Tom & Jerry's "QA" <1> &amp;` exactly. The
  first `&` is a plain ampersand, and the typed `&amp;` is still `&amp;`, not `&`. It also gives:
  - the address https://p01.qa1-dns.example.com;
  - that the portal does not open yet, and opens once its DNS records are in place;
  - the DNS record to create, the same as the service page lists (C3);
  - that the owner is sent a separate email with a link to set a password, which opens once the DNS records are in
    place and works for 24 hours, and what to do once it has expired: ask for a new password on the portal's
    sign-in page.
- [ ] It does not name Sign.net.
- [ ] Sign.net's own email with the set-password link has arrived too, from the portal's name.

**C6 · high · What Sign.net shows**

In the reseller console, click “Accounts” under “Private Label”.

- [ ] The console lists p01.qa1-dns.example.com with the client's email address and QA Starter.

**C7 · critical · The client area before DNS**

As the test client, open the service.

- [ ] The Overview is headed `Tom & Jerry's "QA" <1> &amp;` and shows Status “DNS pending”. The address shows
  as plain text, not a link.
- [ ] Above that heading, WHMCS shows the portal's address as the Domain, and no Username, Server Name or IP address.
- [ ] “Point your domain at your portal” lists the same record as the service page. Its “Copy” button changes to
  “Copied”.
- [ ] “Your package: QA Starter” lists “Documents: 100”, “Seats: 10” and “Templates: 3”, with no Notarisations line
  (QA Starter gives none, so the portal notarises from your own allowance), and under “Add-ons:” shows “5 extra
  seats × 1”.
- [ ] There is no “Open portal” button.
- [ ] Clicking “Check again” twice within a minute gives “You can check again in a minute.” the second time.
  A check that fails gives only “We could not check your portal's address right now. Please try again later.”,
  which G4 shows.

**C8 · critical · Going live**

1. Create the DNS record the service page shows.
2. When it resolves, click “Check again” as the client. The browser may warn about the certificate for a few
   minutes while one is issued.

- [ ] The Status is “Active”. The address is a link, and “Open portal” and “Colours, logos and people” appear.
- [ ] The DNS table is gone.
- [ ] In the admin area, “Domain” reads “Live”.

**C9 · critical · The owner signs in**

1. Open the set-password link from Sign.net's newest email and set a password.
2. Sign in at https://p01.qa1-dns.example.com.

- [ ] The portal opens, using the primary colour from A5.
- [ ] The browser tab's title ends with `Tom & Jerry's "QA" <1> &amp;`, exactly as typed: the portal takes it from
  the name Sign.net holds.
- [ ] “Colours, logos and people” in the client area opens the portal's own page for its organisation. There the owner
  can do what the line under the button says: change the portal's colours and logos, and invite and remove people.

**C10 · high · Create is safe to repeat**

On the active service, run Module Commands → “Create”.

- [ ] It succeeds, and nothing changes: the console still lists one portal on p01.
- [ ] The activity log has no second “created” entry.

**C11 · high · An address in use is refused**

As the test client, order QA Starter again with Portal address `p01.qa1-dns.example.com`.

- [ ] Checkout refuses it: “p01.qa1-dns.example.com is already in use. Choose another portal address.”

**C12 · normal · An order refused before Sign.net is asked**

1. In the admin area, create a QA Starter order (Orders → Add New Order) with its “Portal address” left blank,
   and leave it unpaid.
2. On its service, check that Domain is blank, and run “Create”.
3. Open Addons → Sign.net Reseller → Dashboard.
4. On the service, set Status to “Cancelled” and save. Open the Dashboard again.

- [ ] Step 2 answers “Enter the portal address, for example sign.example.com.” The service's “Needs attention”
  repeats it, and the module log has no new call.
- [ ] In step 3 the Dashboard lists “Provisioning failed” against the service, with the same message. In step 4 it
  no longer does.

**C13 · normal · An address the client never connects**

Do this case last, because it takes four days, or skip it.

1. As the test client, order QA Starter on `late.qa1-dns.example.com` and pay. Do not add its DNS record. Open Addons →
   Sign.net Reseller → Dashboard.
2. From the portal's fourth day, open the Dashboard again.
3. Add the DNS record the service page shows. When it resolves, open the service, then the Dashboard again.

- [ ] In step 1, the Dashboard does not list the new portal.
- [ ] In step 2, “Needs attention” lists “Portal address never connected” against the service, with “Sign.net has no
  record that late.qa1-dns.example.com ever pointed to the portal, so its people may be unable to open it. Open the
  service: Sign.net then checks the address again, and the page shows any DNS record the client still has to add.”
- [ ] After step 3 the Dashboard no longer lists it.

**C14 · normal · An address under Sign.net's own domain**

As the test client, order QA Starter with Portal address `qa1.<staging's own domain>`.

- [ ] Checkout refuses it: “QA Starter: Choose an address on a domain of your own, such as sign.example.com.”

**C15 · normal · A live portal whose DNS Sign.net cannot confirm**

1. Remove the DNS record you made in C8. When it no longer resolves, click “Refresh from Sign.net” on the p01
   service.
2. Open the service as the test client.
3. Put the record back. When it resolves, click “Check again” as the client.

- [ ] In step 1:
  - “Domain” reads “Live before; Sign.net cannot confirm its DNS right now”, with “If the portal does not open,
    check its DNS records, then use "Retry domain attach".” and the record you removed;
  - the addon's Dashboard does not list the service.
- [ ] In step 2:
  - the Status is still “Active”, and “Open portal” and “Colours, logos and people” are still there;
  - “Your portal's DNS records” says “We could not confirm your portal's DNS records just now. If your portal does
    not open, check that these records are still in place.”, and lists the record with “Check again” under it.
- [ ] After step 3 the DNS records are gone from the page, and “Domain” reads “Live”.

### D. Suspension

All on the p01 service, with the owner signed in to the portal from C9.

**D1 · critical · Suspend**

Run Module Commands → “Suspend”, with the reason `QA suspension test`.

- [ ] “Portal status” reads “Suspended” with “by you since <date>. Reason: QA suspension test”.
- [ ] The client area shows “Suspended” and “Your portal is suspended, so nobody can sign in to it. Please
  contact us.” It has no “Open portal” button.
- [ ] On the portal, the owner has been signed out:
  - signing in with the right password is refused, and the page says the portal is suspended;
  - with a wrong password, it says only that the email or password is wrong.
- [ ] The console's Accounts list shows “Suspended by you” beside the address. Opening the row shows, under
  “Suspension”, “Since <date> · Reason: QA suspension test”.

**D2 · critical · Unsuspend**

Run Module Commands → “Unsuspend”.

- [ ] “Portal status” reads “Active”, the owner can sign in again, and the client area shows “Active” with
  its links.

**D3 · high · Sign.net suspends the portal**

D3 and D4 need Sign.net to act on staging while you test, so arrange a time with them first.

1. Ask Sign.net to suspend p01, with the reason `QA platform test`.
2. In WHMCS, the service is still Active. Click “Refresh from Sign.net”.
3. Run “Suspend”, then “Unsuspend”.

- [ ] After step 2:
  - “Portal status” reads “Suspended”, with “by Sign.net since <date>, and only Sign.net can lift it. Reason:
    QA platform test”;
  - “Needs attention” says “WHMCS shows this service Active, but the portal is suspended.”;
  - the addon's Dashboard lists “Suspended in Sign.net, Active in WHMCS”, and says that “Its users cannot sign in”.
- [ ] In step 3, Suspend succeeds, the activity log says the portal “was already suspended outside WHMCS”, and the
  console still says “Suspended by sign.net”: your suspension never takes over Sign.net's.
- [ ] Unsuspend is refused: “Suspended by Sign.net: QA platform test. Only Sign.net can lift this suspension;
  contact Sign.net support.”
- [ ] After step 3, the addon's Dashboard lists “Suspended outside WHMCS”, saying that only Sign.net can lift a
  suspension Sign.net made.

**D4 · high · Sign.net lifts it**

1. Ask Sign.net to lift p01's suspension.
2. In WHMCS, run “Unsuspend”.

- [ ] Unsuspend succeeds, and “Portal status” reads “Active”.

**D5 · normal · Suspended in WHMCS, active in Sign.net**

1. Run “Suspend” in WHMCS.
2. In the console's Accounts list, open the p01 row, click “Unsuspend”, and confirm with “Unsuspend”.
3. In WHMCS, click “Refresh from Sign.net”.
4. Run “Unsuspend” in WHMCS.

- [ ] After step 3:
  - “Needs attention” says “WHMCS shows this service Suspended, but the portal is active.”;
  - the Dashboard lists “Suspended in WHMCS, active in Sign.net”, with “The portal still opens for its users.”
- [ ] Step 4 succeeds.

**D6 · high · A suspension made in the console stays until you lift it**

WHMCS lifts on its own only the suspensions it made. This case lets WHMCS try to lift one made in the console,
the way it does when a client pays an overdue invoice.

1. In the console's Accounts list, open the p01 row, click “Suspend” in its Suspension box, give the reason
   `QA console test`, and click “Suspend” in the dialog.
2. In WHMCS, run Module Commands → “Suspend” with the reason `Overdue on Payment`.
3. Open the addon's Dashboard.
4. Make sure System Settings → Automation Settings has “Enable Unsuspension” ticked. On the p01 service, set Next
   Due Date to today and save, then generate the client's due invoices from the client's summary page, so the
   service has an unpaid invoice. Add credit of at least that invoice's total to the client, then sign in to the
   client area as the client, open the invoice and apply the credit.
5. In Utilities → Module Queue, click “Retry” on that service's Unsuspend.
6. On the service's page, run Module Commands → “Unsuspend”.

- [ ] Step 2 succeeds, and the activity log has “Sign.net: portal p01.qa1-dns.example.com was already suspended
  outside WHMCS, and stays so for service #<id>. WHMCS does not lift that suspension on its own.”
- [ ] In step 3, “Needs attention” lists “Suspended outside WHMCS”, with “The portal holds a suspension made outside
  WHMCS, so WHMCS does not lift it when the client pays. If you made it in the Sign.net console, lift it there, or
  unsuspend the service from its page in WHMCS. If Sign.net made it, only Sign.net can lift it.”
- [ ] After step 4:
  - the invoice is paid, but the service is still Suspended;
  - WHMCS's module queue lists the failed Unsuspend, answered “Not unsuspended: the portal was suspended outside
    WHMCS, so WHMCS does not lift that suspension on its own. Lift it in the Sign.net console, or run Unsuspend on
    the service's page in WHMCS.”;
  - the console still shows p01 “Suspended by you”, with the reason QA console test.
- [ ] Step 5 is refused with the same message, and p01 stays suspended.
- [ ] Step 6 succeeds:
  - “Portal status” reads “Active”, and the console no longer shows p01 suspended;
  - the Dashboard no longer lists the service;
  - the activity log has “Sign.net: portal p01.qa1-dns.example.com unsuspended for service #<id>, lifting a
    suspension made outside WHMCS.”

**D7 · normal · A suspension the console puts in place of WHMCS's**

WHMCS lifts on its own only the suspension it made, so not one the console makes after lifting WHMCS's.

1. In WHMCS, run Module Commands → “Suspend” with the reason `Overdue on Payment`.
2. In the console's Accounts list, open the p01 row, click “Unsuspend” and confirm with “Unsuspend”. Then click
   “Suspend” in its Suspension box, give the reason `QA console test`, and click “Suspend” in the dialog.
3. Pay an overdue invoice as the client, as D6 step 4 does.
4. Open the addon's Dashboard.
5. On the service's page, run Module Commands → “Unsuspend”.

- [ ] After step 3:
  - the invoice is paid, but the service is still Suspended;
  - WHMCS's module queue lists the failed Unsuspend, answered “Not unsuspended: the portal was suspended outside
    WHMCS, so WHMCS does not lift that suspension on its own. Lift it in the Sign.net console, or run Unsuspend on
    the service's page in WHMCS.”;
  - the console still shows p01 “Suspended by you”, with the reason QA console test.
- [ ] In step 4, the Dashboard lists “Suspended outside WHMCS”.
- [ ] Step 5 succeeds, and “Portal status” reads “Active”.

**D8 · normal · A suspension the console lifted before the client pays**

1. In the console, suspend p01 with the reason `QA console test`, as D6 step 1 does.
2. In WHMCS, run Module Commands → “Suspend” with the reason `Overdue on Payment`.
3. In the console's Accounts list, open the p01 row, click “Unsuspend” and confirm with “Unsuspend”.
4. Pay an overdue invoice as the client, as D6 step 4 does.

- [ ] After step 4:
  - the invoice is paid, and the service is Active;
  - the activity log has “Sign.net: portal p01.qa1-dns.example.com was no longer suspended, so nothing was lifted
    for service #<id>.”

**D9 · normal · A suspension an earlier version recorded**

Earlier versions did not record when WHMCS's own suspension began, so the plugin tells such a suspension by
WHMCS's suspension reason instead. This case clears that record, which looks the same to the plugin.

1. Run Module Commands → “Suspend” with the reason `Overdue on Payment`.
2. In WHMCS's database, run:

   ```sql
   UPDATE mod_signnet_services SET whmcs_suspended_at = NULL WHERE service_id = <id>;
   ```

3. Click “Refresh from Sign.net”, then open the addon's Dashboard.
4. In the console's Accounts list, open the p01 row, click “Unsuspend” and confirm with “Unsuspend”. Then click
   “Suspend” in its Suspension box, give the reason `QA console test`, and click “Suspend” in the dialog.
5. Run the SQL of step 2 again, click “Refresh from Sign.net”, and open the Dashboard.
6. Run Module Commands → “Unsuspend”.

- [ ] In step 3, the Dashboard does not list the service: its portal's suspension has WHMCS's reason.
- [ ] In step 5, the Dashboard lists “Suspended outside WHMCS”: the console's reason is not WHMCS's.
- [ ] Step 6 succeeds, and “Portal status” reads “Active”.

**D10 · normal · Two commands at once**

WHMCS can hold back a second request of the same browser session until the first is done, so this case needs two.

1. Sign in to the admin area in a second browser too, and open the p01 service in both.
2. In the first, run Module Commands → “Suspend”, and straight after it “Unsuspend” in the second.

- [ ] Unsuspend waits for Suspend: both succeed, the activity log has “Sign.net: portal p01.qa1-dns.example.com
  suspended for service #<id>.”, then “… unsuspended for service #<id>.”, and “Portal status” reads “Active”.
- [ ] If Sign.net takes more than five seconds over Suspend, Unsuspend answers “Another command on this service is
  still running. Try again in a minute.” and changes nothing. Run it again.

### E. Plan changes

Also on the p01 service.

**E1 · high · Change an add-on's quantity**

1. On the service, set the quantity of the “5 extra seats” configurable option (`addon_QA1-SEATS`) to 3, and
   save.
2. Run Module Commands → “Change Package”.

- [ ] “Package” shows “Add-ons: QA1-SEATS × 3”, and the client area shows “5 extra seats × 3”.
- [ ] The activity log has “Sign.net: Add-on QA1-SEATS goes from 1 to 3 by replacing its attachment.
  (service #<id>)”.

**E2 · normal · Remove an add-on**

1. Set the quantity to 0 and save.
2. Run “Change Package”.

- [ ] The “Add-ons:” line is gone.

**E3 · high · Swap the package**

1. Change the service's product to QA Pro, set 5 extra seats to 1, and save.
2. Run “Change Package”.

- [ ] “Package” reads “QA Pro (QA1-PRO)”, with “Add-ons: QA1-SEATS × 1”.
- [ ] The activity log has “Sign.net: Package QA1-START is swapped: the portal holds no package for a moment, and
  its carried credit is written off. (service #<id>)”.
- [ ] The Dashboard's “Allocated now” for p01 has moved from QA Starter's quantities (Documents 100, Seats 5,
  Templates 3, Notarisations 0) to QA Pro's plus the add-on's 5 seats (500, 25, 10, 20).

**E4 · normal · Apply plan changes nothing when nothing changed**

Click “Apply plan”.

- [ ] It succeeds, and the portal's package and add-ons are unchanged.

**E5 · normal · An attached add-on's grants are fixed**

1. Go to Add-ons → QA1-SEATS → “Edit”.
2. Change the price to 6.00 and click “Save changes”.

- [ ] The “Granted per unit” boxes are disabled, with “This add-on has been attached to a portal, so what one
  unit grants can no longer change. Its name, description, price and status still can.”
- [ ] Saving says “Add-on QA1-SEATS was saved.”

**E6 · normal · A swap to an archived package changes nothing**

1. On the addon's Packages page, click “Archive” on QA1-START.
2. Change the p01 service's product to QA Starter and save. Run “Change Package”.
3. Click “Refresh from Sign.net”.
4. Click “Activate” on QA1-START, then change the service's product back to QA Pro, save, and click “Apply plan”.

- [ ] Step 2 answers “The package QA1-START is archived in Sign.net.”
- [ ] After step 2, the Dashboard lists “Package or add-ons not applied”, with the same message and “Run Apply plan
  on the service.” After step 4 it no longer does.
- [ ] The activity log has no new “Sign.net: Package QA1-PRO is swapped…” line.
- [ ] After step 3, “Package” still reads “QA Pro (QA1-PRO)”, with “Add-ons: QA1-SEATS × 1”.

**E7 · normal · A smaller package frees the allowance at once**

1. Change the p01 service's product to QA Starter and save. Run “Change Package”, then open the Dashboard.
2. Change the product back to QA Pro and save. Run “Change Package” again.

- [ ] After step 1, “Allocated now” counts QA Starter's quantities plus the add-on's 5 seats for p01 (Documents
  100, Seats 10, Templates 3, Notarisations 0).
- [ ] After step 2, it is back at E3's figures.

Sign.net still counts QA Pro's quantities in this cycle's bill, as INSTALL.md's “Plan changes” says.

**E8 · high · A package changed in the console**

p01 holds QA Pro, as its product sells.

1. On the console's Accounts list, click p01 to open it, then “Remove package”, and confirm.
2. Open Addons → Sign.net Reseller → Dashboard. On the service, click “Refresh from Sign.net”.
3. Click “Apply plan”. Open the Dashboard again.
4. In the console, click “Remove package” on p01 again, then “Assign package”, and give it QA Starter. Open the
   Dashboard again.
5. On the service, click “Apply plan”. Open the Dashboard again.

- [ ] In step 2, “Needs attention” lists “Portal holds no package” against the service, with “Its people cannot
  make templates until it has one, and what else they use comes straight from your allowance. Run Apply plan on
  the service.” The service's “Package” reads “None” in red, then “The portal holds no package.” and the same
  sentence about what its people can do.
- [ ] After step 3, “Package” reads “QA Pro (QA1-PRO)”, with “Add-ons: QA1-SEATS × 1”, and the Dashboard no longer
  lists the service.
- [ ] In step 4, the Dashboard lists “Portal holds another package than its product sells”, with “Sign.net lists it
  with QA Starter (QA1-START). Run Apply plan on the service to give it the package its product sells, or change
  the service's product.”
- [ ] After step 5, the Dashboard no longer lists the service.

**E9 · high · An edited package leaves the portals that hold it as they are**

1. On the addon's Packages page, click “Edit” on QA1-PRO, set Included Documents to 600, and click “Save
   changes”.
2. On the p01 service, click “Apply plan”, then “Refresh from Sign.net”.
3. Click “Edit” on QA1-PRO again, set Documents back to 500, and click “Save changes”.

- [ ] In step 1, the edit form says “1 portal(s) hold this package now.”
- [ ] After step 2, “Package” still shows “Documents 500” under “Allocated:”.

**E10 · high · A product add-on leaves the portal alone**

1. In **System Settings → Product Addons**, create “QA add-on”. In its Module Settings, choose “Sign.net Private
   Label” and the package QA Starter, and set “Automated termination” to “Always”. Let QA Pro offer it.
2. On the p01 service, add “QA add-on” with the status Active.
3. On the add-on's own page, run “Create”, “Suspend” and “Terminate”.
4. Open the p01 service in the console, and as the test client.
5. Delete “QA add-on”, first from the service, then in Product Addons.

- [ ] Each command of step 3 answers “Sign.net extras are sold as configurable options, not as product add-ons. Set
  this add-on's module to none. Nothing was changed on the portal.”
- [ ] In step 4, p01 is live on QA Pro, and the client's page shows it as before.

### F. Existing portals

**F1 · high · An address Sign.net already has**

1. In the console, click “Accounts” under “Private Label”, then “Provision Account”.
2. Set “Domain Path” to `p02.qa1.example.com`, and choose QA Starter under “Starts on”, where it reads “QA
   Starter (<price>)”. Fill in the owner and “App Name” as you like, and click “Provision Account”.
3. As the test client, order QA Starter with Portal address `p02.qa1.example.com`, and pay for it. WHMCS
   cannot see Sign.net's addresses, so checkout accepts it.

- [ ] After step 2, the console says “Account provisioned: p02.qa1.example.com, on its package.”
- [ ] The service stays Pending. Its Create failed with “p02.qa1.example.com is already in use on Sign.net, by a
  live portal or by a deleted one whose domain was connected. Ask the customer for another portal address, or use
  "Link existing portal" if a live portal of yours has it. Then run Create again.”
- [ ] The Dashboard lists “Provisioning failed”, with the same message.

**F2 · high · Link an existing portal**

1. On the F1 service, set Domain to `https://p02.qa1.example.com/`, as a browser shows the address, and save. Its
   Create failed, so WHMCS has not filled the field in.
2. Click “Link existing portal”. Open Addons → Sign.net Reseller → Dashboard.
3. Run “Create” on the service.

- [ ] Step 2 succeeds. On the service page:
  - the Username is the console portal's tenant id, and Domain reads `p02.qa1.example.com`;
  - the Sign.net fields show p02;
  - “Needs attention” says “WHMCS shows this service Pending, but the portal is live. Run Create: the portal then gets
    the package the service sells, and WHMCS activates the service and sends the client its welcome email.”
- [ ] The Dashboard lists “Pending in WHMCS, live in Sign.net”.
- [ ] The activity log has “Sign.net: service #<id> linked to the existing portal p02.qa1.example.com, owned by
  <owner>.”, where <owner> is the email address you gave the owner in F1.
- [ ] Step 3 succeeds: the service is Active, “Package” reads “QA Starter (QA1-START)”, the Dashboard no longer lists
  the service, and WHMCS's “Your portal has been set up” arrives.
- [ ] As the client, the service's page has the “App Name” you gave p02 in F1 as its heading.

**F3 · normal · When linking is refused**

1. On the F2 service, click “Link existing portal” again.
2. Create a second QA Starter order in the admin area (Orders → Add New Order), and leave it unpaid.
3. Set that service's Domain to `p02.qa1.example.com`, save, and click “Link existing portal”.
4. Set its Domain to `p08.qa1.example.com`, save, and click it again.
5. Cancel that order.

- [ ] Step 1 says “This service already manages a portal. Unlink it first.”
- [ ] Step 3 says “That portal is linked to service #<id>.”
- [ ] Step 4 says “No portal of yours matches the tenant id in Username or the hostname in Domain.”

**F4 · high · Unlink, which keeps the portal**

1. On the F2 service, click “Unlink (keeps the portal)”.
2. Click “Link existing portal”.
3. Click “Unlink (keeps the portal)” again. Set Domain to `p01.qa1-dns.example.com`, save, and click “Link existing
   portal”.
4. Set Domain back to `p02.qa1.example.com`, and Username to `00000000000000000000000000000000`, a tenant id no
   portal has. Save, and click “Link existing portal”.
5. Empty Username, save, and click “Link existing portal”.

- [ ] After step 1:
  - “Sign.net portal” reads “Unlinked: this service no longer manages a portal. Portal address:
    p02.qa1.example.com”;
  - the service's Username is empty, and its Domain still reads `p02.qa1.example.com`;
  - the client area shows “No portal” and “This service has no portal. If you expected one, please contact us.”,
    and not p02's address;
  - the console still lists p02;
  - the activity log has “Sign.net: service #<id> unlinked from the portal p02.qa1.example.com (tenant <id>); the
    portal itself was not changed.”
- [ ] Step 2 links it again.
- [ ] Step 3 says “That portal is linked to service #<id>.”, with the p01 service's id: the address in Domain says
  which portal is meant.
- [ ] Step 4 says “Username and Domain do not name the same portal. Correct or empty the wrong one, save, and try
  again.”
- [ ] Step 5 links p02 again.

**F5 · normal · Retry domain attach**

On the p01 service, click “Retry domain attach”.

- [ ] It succeeds and changes nothing, because p01 is already attached. It is the fix for a “Domain” that
  reads “Not attached”.

**F6 · normal · Unlinking needs no working server**

You type the API key in again in step 5, so have it at hand.

1. Edit the server, clear its Password, and save.
2. On the F2 service, click “Unlink (keeps the portal)”.
3. Run “Terminate” on it. Then set its status back to Active, and save.
4. Run “Create” on it. Open Addons → Sign.net Reseller → Dashboard.
5. Enter the API key in the server's Password again, and save.
6. On the F2 service, click “Link existing portal”. Open the Dashboard again.

- [ ] Step 2 succeeds, and “Sign.net portal” reads “Unlinked: this service no longer manages a portal. Portal
  address: p02.qa1.example.com”.
- [ ] Step 3 succeeds too: with no portal left to delete, WHMCS marks the service Terminated.
- [ ] Step 4 is refused with “The Sign.net server has no API key: enter the snk_ key in its Password field.”, and the
  Dashboard lists “Provisioning failed” against the service, with the same message.
- [ ] Step 6 links the portal again, and the Dashboard no longer lists the service.

**F7 · normal · The Dashboard follows an address attached later**

Sign.net can attach a portal's address some time after it makes the portal. It attaches this run's addresses
straight away, so this case writes the earlier state by hand.

1. Between two runs of WHMCS's cron, run this in WHMCS's database for the p01 service:

   ```sql
   UPDATE mod_signnet_services
   SET domain_json = '{"attached":false,"verified":false,"records":[],"note":null}' WHERE service_id = <id>;
   ```

2. Open the addon's Dashboard.
3. Open the service in the admin area, then the Dashboard again.
4. Run the statement of step 1 again. Run the cron, then open the Dashboard without opening the service.

- [ ] In step 2, the Dashboard lists “Portal address not attached yet”, with “Sign.net has not attached
  p01.qa1-dns.example.com to its hosting yet, so the portal does not open.”
- [ ] In step 3, the Dashboard no longer lists it: opening the service page stored what Sign.net says now.
- [ ] In step 4, the Dashboard does not list it either: the cron asked Sign.net. If it does, wait an hour and run
  the cron again: it asks about one portal at most once an hour, and about five portals a run.

**F8 · normal · Linking a portal nobody is on**

1. On the F2 service, click “Unlink (keeps the portal)”.
2. Ask Sign.net to remove p02's owner, so that nobody is on it.
3. Click “Link existing portal”.

- [ ] Step 3 succeeds, and “Owner” shows the client's name and email address.
- [ ] The activity log has “Sign.net: the portal p02.qa1.example.com had no owner, so the client was made its owner
  (<client's email>). Sign.net emails them a link to set their password.”, and that email arrives. If the owner you
  gave p02 in F1 was the client, the entry ends instead with “Sign.net sent them no email: click "Resend owner
  invite" if they have no password yet.”

**F9 · critical · Import a portal**

1. In the console, provision `p33.qa1.example.com` on QA Starter as in F1, with the test client's name and email
   address as its owner's.
2. On Addons → Sign.net Reseller → Portals, click “Import existing portals”, then “Import” beside p33.
3. Click “Choose” beside the test client. Click “Import this portal” with the form as it is.
4. Under “Product and billing cycle”, choose “QA Starter (#<id>): Monthly, 19.00 <currency>”. Set “Next due date” to a
   day two months from now, and choose the payment gateway you can mark paid by hand. Click “Import this portal”.
5. Open the new service, then its order.

- [ ] In step 2, the list has p33, with its owner, “QA Starter (QA1-START)” and the day you made it. It has neither
  p01 nor p02, which services manage. Above it stands how many portals it has. p33's page asks “Whose portal is it?”.
  It has searched for the owner's address, so it lists the test client, but it has chosen nobody.
- [ ] Step 3 imports nothing. It says “Choose a product and billing cycle.” and “Give a next due date after today.”,
  and also “Choose a payment method.” if the client has none of their own.
- [ ] Step 4 says “p33.qa1.example.com is imported: service #<id> for <client> (#<id>), on order #<id>.”, “WHMCS bills
  them 19.00 <currency> monthly, next due on <date>. It invoices that payment as for any service: the import itself
  asked for no invoice and no email.” and “The portal's owner signs in as <client's email>.” The list below no longer
  has p33.
- [ ] The service is Active. Its Registration Date is today, its Next Due Date is the day you chose, and its Recurring
  Amount is 19.00. Its Username is p33's tenant id. Its Domain and “Portal address” read `p33.qa1.example.com`. Its
  Sign.net fields show p33 with “QA Starter (QA1-START)”, and there is no “Needs attention”.
- [ ] The order is Active. On the client's profile, the Invoices and Emails tabs list nothing new.
- [ ] The activity log has “Sign.net: service #<id> linked to the existing portal p33.qa1.example.com, owned by
  <client's email>.” In the module log, every Sign.net call since step 2 starts “GET”, except “POST
  /api/v1/auth/token”: nothing changed the portal.
- [ ] Write down whether your own staff got an email about the order, whether WHMCS's activity log says that it ran the
  module's Create for the service, and, if you use fraud protection, whether WHMCS checked the order. Its
  documentation does not say.

**F10 · high · A portal with add-ons, on an address a service has**

1. As the test client, order QA Starter on `p34.qa1.example.com` with “5 extra seats” set to 2, and pay. In the
   console's Accounts list, open the p34 row, click “Add add-on”, and add one unit of QA1-TAGS, which QA Starter does
   not offer since B10.
2. On its service, click “Unlink (keeps the portal)”. On the addon's Portals tab, click “Import existing portals”.
3. Set the service's Status to Cancelled and save. Reload the list, and click “Import” beside p34.
4. Import p34 for the test client as in F9, with a next due date three days from now.
5. On the new service, click “Apply plan”.

- [ ] In step 2, p34 has no “Import”. Beside it stands “Service #<id> (Active) of <client> (#<id>) already has this
  portal's address or tenant id, so importing would bill it twice. Anyone can order an address. If the portal is this
  client's, put the tenant id <id> in the service's Username, choose the Sign.net server, save, and click "Link
  existing portal": they then control the portal. If it is not, correct the service's Portal address, Domain and
  Username first, or set its Status to Cancelled if they no longer have it.”
- [ ] In step 3, p34 has “Import”. Its page says that it holds “QA Starter (QA1-START)” and both add-ons, “QA1-SEATS ×
  2” and “QA1-TAGS × 1”.
- [ ] Step 4 says “WHMCS bills them 29.00 <currency> monthly, next due on <date>. …”: the product's 19.00, and 5.00
  for each unit of “5 extra seats”, which reads 2 on the service.
- [ ] It also warns “WHMCS bills nothing for these add-ons of the portal, because the product does not sell them or
  they have no price in <currency> for this billing cycle: QA1-TAGS × 1. To bill for them, raise Recurring Amount on
  the service.”
- [ ] Step 5 succeeds, and “Package” still reads “QA Starter (QA1-START)”, with both add-ons.

**F11 · high · The first invoice after an import**

1. In System Settings → Automation Settings, check that “Invoice Generation” is 3 days or more.
2. Run `php -q <path to>/crons/cron.php do --CreateInvoices`, look at the client's invoices, then run it again.
3. Terminate p33 and p34.

- [ ] The first run makes one invoice for F10's new service: 29.00, due on the day you chose, with no setup fee. It
  makes none for F9's service, which is due in two months.
- [ ] The second run makes no other.

**F12 · high · Choosing the client**

1. Add two clients: Pat O'Hara, of the company `O'Hara & Sons`, and Olive O'Hara, with no company. Give each an alias of
   the second mailbox as email address. Set Olive's Status to Closed.
2. In the console, provision `p35.qa1.example.com` on QA Pro as in F1, with another alias as its owner's email address,
   one no client has.
3. As the test client, order QA Pro with Portal address `p35.qa1.example.com`, and do not pay. On the Portals tab,
   click “Import existing portals”.
4. Cancel that order. Reload the list, and click “Import” beside p35.
5. Under “Find a client”, type `O'Hara`, and click “Search”.
6. Click “Choose” beside O'Hara & Sons, and open the list under “Product and billing cycle”.

- [ ] In step 3, p35 has no “Import”. Beside it stands what F10 says, about the unpaid order's service, which is
  “(Pending)”. It ends in “If an import made it more than five minutes ago, it was cut off: cancel its order, then
  import the portal again.”
- [ ] Step 4 says “No client matches "<the owner's address>".”
- [ ] Step 5 lists “O'Hara & Sons (#<id>)” and “Olive O'Hara (#<id>)”, exactly like that. Olive has “WHMCS takes no
  orders for a closed client.” in place of “Choose”.
- [ ] Step 6 warns “The portal's owner signs in as <address>, which is neither this client's email address nor that of
  one of its users. Check that this is the right client: importing gives them control of the portal, and leaves its
  owner as it is.”
- [ ] “QA Pro (#<id>): Monthly, 49.00 <currency>” is the first product on the list. QA Starter's line ends in “(sells
  another package)”.

**F13 · high · A retired product, a free one, and who may import**

1. On QA Pro's Details tab, tick “Retired” and save. Import p35 for O'Hara & Sons on QA Pro, with a next due date a
   month from now. Then untick “Retired” and save.
2. On QA1-START, click “WHMCS product” and create the product “QA Free”. On its Pricing tab choose “Free”, on its
   Details tab tick “Hidden”, and save.
3. In the console, provision `p36.qa1.example.com` on QA Starter as in F1. Import it for the test client on QA Free,
   leaving “Next due date” empty.
4. Give an administrator a role that may open the addon (A1) but lacks the permission “Add New Order”. Sign in as
   them, open the Portals tab, and click “Import existing portals”.
5. Sign in as yourself again, and terminate p35 and p36.

- [ ] Step 1 imports p35, though WHMCS sells QA Pro to nobody meanwhile.
- [ ] In step 3, the product reads “QA Free (#<id>): Free”. The page then says “The product is free, so WHMCS never
  invoices it. It was told to send them no email about this.” The service is Active, and its billing cycle is Free
  Account.
- [ ] In step 4, the page says only “Importing a portal places an order, and your administrator role may not add
  orders. It needs the permission "Add New Order".”

**F14 · normal · Importing a portal nobody is on**

1. In the console, provision `p37.qa1.example.com` on QA Starter as in F1. Ask Sign.net to remove its owner, so that
   nobody is on it.
2. Click “Import” beside it. Under “Find a client”, type the test client's email address, and click “Search”. Import
   p37 for them as in F9, without ticking the box at the end of the form.
3. Tick the box, and click “Import this portal” again.
4. Terminate p37.

- [ ] The list says “None” under “Owner”, and p37's page “None. Nobody is on this portal yet.”
- [ ] Step 2 is refused with “Nobody is on this portal, so importing it makes the client its owner. Tick the box to
  agree.” The form still holds what you entered.
- [ ] Step 3 says “The client is now the portal's owner. WHMCS's activity log says whether Sign.net emailed them a
  link to set their password.” The activity log has F8's entry about the owner, for p37, and “Owner” on the service
  page names the client.

### G. Deleting portals

**G1 · critical · Terminate**

1. On the p01 service, run Module Commands → “Terminate” and confirm.
2. Open Addons → Sign.net Reseller → Dashboard.
3. On the service, click “Allow deletion”.
4. Run “Terminate” again.

- [ ] Step 1 is refused with “Not deleted: deleting a portal is permanent, and this product does it only after the
  client asks to cancel. This service has no cancellation request. To delete the portal anyway, click "Allow
  deletion", then run Terminate within an hour.” The service's “Needs attention” repeats it, and the console
  still lists p01.
- [ ] After step 2, “Needs attention” lists “Termination refused, portal still live”, with the same message and
  “Its users can still sign in. Suspending the service stops that.”
- [ ] Step 3 succeeds, and deletes nothing: the console still lists p01. The service's “Needs attention” and the
  Dashboard read “Deletion is allowed for another <n> min. Run Terminate to delete the portal.” in place of the
  refusal, and the activity log has “Sign.net: deletion of the portal p01.qa1-dns.example.com (tenant <id>) was
  allowed for service #<id>. A Terminate run within an hour deletes it.”
- [ ] Step 4 succeeds. “Portal status” reads “Deleted”, with “The portal was deleted. If its domain was ever
  connected, its address can never be used again.”
- [ ] The client area shows “Deleted” and “This portal has been deleted.”
- [ ] The console no longer lists p01.
- [ ] The Dashboard's “Allocated now” has dropped by what p01 held: QA Pro's quantities, plus the 5 seats of
  its add-on.
- [ ] The activity log has “Sign.net: portal p01.qa1-dns.example.com (tenant <id>) deleted for service #<id>.”

**G2 · high · Terminating again is safe**

Run “Terminate” on the same service again.

- [ ] It succeeds.

**G3 · high · A deleted portal keeps an address whose domain was connected**

p01's domain was connected in C8.

1. In the admin area, create a QA Starter order (Orders → Add New Order) with its “Portal address” left blank,
   and leave it unpaid. Create reads “Portal address” first, so an address there would make a real portal.
2. Set its service's Domain to `p01.qa1-dns.example.com`, save, and run “Create”.
3. Cancel the order.

- [ ] Create is refused: “p01.qa1-dns.example.com is already in use on Sign.net, by a live portal or by a deleted
  one whose domain was connected. Ask the customer for another portal address, or use "Link existing portal" if a
  live portal of yours has it. Then run Create again.”

**G4 · normal · A portal deleted outside WHMCS**

1. As the test client, open the F2 service, which lists p02's DNS record, and keep the page open.
2. On the console's Accounts list, click “Deprovision” on p02, which is linked to the F2 service, and confirm.
3. On the client's open page, click “Check again”.
4. In WHMCS, open the service, then click “Refresh from Sign.net” on it.
5. Run “Create”.
6. Run “Terminate”.

- [ ] Step 3 gives only “We could not check your portal's address right now. Please try again later.” The
  activity log has “Sign.net: portal p02.qa1.example.com (tenant <id>) of service #<id> was found already deleted
  in Sign.net.” and “Sign.net: "Check again" on service #<id> failed: This service's portal was deleted. Run
  Create to give the service a new one, or Terminate to end it.”
- [ ] In step 4:
  - “Portal status” reads “Deleted”, with “The portal was deleted. If its domain was ever connected, its address
    can never be used again.”;
  - “Needs attention” says “WHMCS shows this service Active, but its portal was deleted. Run Create to give the
    service a new one, or Terminate to end it.”;
  - the client area shows “Deleted” and “This portal has been deleted.”;
  - the Dashboard lists “Portal deleted, Active in WHMCS”;
  - “Refresh from Sign.net” answers “This service's portal was deleted. Run Create to give the service a new one,
    or Terminate to end it.”, and neither it nor reloading the pages adds a call to the module log.
- [ ] Step 5 makes a new portal on p02.qa1.example.com, whose domain was never connected, so its address was free.
  If Sign.net says the address is already in use, it could not read the domain when p02 was deleted: use another
  address.
- [ ] Step 6 deletes it.

**G5 · normal · Deleting a WHMCS service whose portal is live**

1. Order and pay QA Starter on `p03.qa1.example.com`.
2. Delete that service in WHMCS. Open Addons → Sign.net Reseller → Dashboard.
3. On a service of the test client without a portal (add an unpaid QA Starter order if you need one), set Username
   to the tenant id the Dashboard gives, save, and click “Link existing portal”. Open the Dashboard again.
4. Delete that service too, then click “Deprovision” on p03 on the console's Accounts list, and confirm.
5. In the admin area (Orders → Add New Order), order QA Starter on `p03.qa1.example.com` again, then run “Create”
   on its service.

- [ ] The activity log has “Sign.net: WHMCS service #<id> was deleted, but its Sign.net portal p03.qa1.example.com
  (tenant <id>) is still active. Delete it in your Sign.net console, link it to another service, or import it under
  Addons > Sign.net Reseller > Portals.”
- [ ] The Dashboard lists “WHMCS service deleted, portal still live”, against “#<id> (deleted)”, with “Delete the
  portal (tenant <id>) in your Sign.net console, link it to another service, or import it on the Portals tab.” That
  tab's “Import existing portals” lists p03, with “Import”.
- [ ] Step 3 succeeds, the service's Sign.net fields show p03, and the Dashboard no longer lists the deleted service.
  In the activity log, the entry that says the service was linked ends “Service #<id> no longer has it.”, with the
  deleted service's id.
- [ ] After step 4 the Dashboard lists neither service.
- [ ] Step 5 makes a new portal: p03's domain was never connected, so its address was free. If Sign.net says the
  address is already in use, it could not read the domain when p03 was deleted.

**G6 · normal · The cron deletes after a cancellation request**

1. Order and pay QA Starter on `p04.qa1.example.com`.
2. As the client, request its cancellation, choosing Immediate.
3. Run `php -q <path to>/crons/cron.php do --CancellationRequests`, or wait for the next day: WHMCS's cron looks for
   cancellation requests once a day.

- [ ] The service is cancelled, and the console no longer lists p04.

**G7 · high · A product that never deletes on its own**

1. Set QA Starter's “Automated termination” to “Never”.
2. Order and pay it on `p05.qa1.example.com`, request cancellation with Immediate, and run the cron as in G6.
3. In Utilities → Module Queue, click “Retry” on that service's Terminate.
4. On the service, click “Allow deletion”, then run “Terminate”.
5. Set the setting back to “Only after a cancellation request”.

- [ ] After step 2:
  - p05 still exists;
  - the module's answer to the cron's Terminate, in WHMCS's module queue, is “Not deleted: deleting a portal is
    permanent, and this product never does it on its own. To delete the portal, click "Allow deletion", then
    run Terminate within an hour.”
- [ ] Step 3 is refused with the same message, and p05 still exists.
- [ ] Step 4 deletes it.

**G8 · normal · A live portal whose WHMCS service has ended**

1. Order and pay QA Starter on `p11.qa1.example.com`.
2. On its service page, set Status to “Fraud” and save. Changing the status by hand runs no module command, so
   the portal is left as it is.
3. Open Addons → Sign.net Reseller → Dashboard.
4. On the service, click “Allow deletion”, then run Module Commands → “Terminate” and confirm.

- [ ] After step 2, the service's “Needs attention” says “WHMCS shows this service Fraud, but the portal still
  exists.”
- [ ] After step 3, “Needs attention” lists “Fraud in WHMCS, live in Sign.net”, with “The portal was not deleted,
  so you are still billed for its package, and its users can sign in unless it is suspended. To delete it, click
  "Allow deletion" on the service, then run Terminate within an hour.”
- [ ] Step 4 deletes the portal, and the Dashboard no longer lists the service.

**G9 · normal · A service with a deleted service's id**

WHMCS can give a new service the id of a deleted one: MySQL 5.7 and MariaDB before 10.2.4 can after a restart,
and a database import can too. The plugin tells the two apart by the WHMCS order each service came from, so this case
changes the order the plugin recorded for a service, which looks the same to it.

1. Order and pay QA Starter on `p12.qa1.example.com`, and note the service's id.
2. From the service's page, move the service to another client (create a second client first if you need one),
   click “Refresh from Sign.net”, look at “Owner”, then move it back to the test client.
3. In WHMCS's database, run:

   ```sql
   UPDATE mod_signnet_services SET order_id = order_id + 1000000 WHERE service_id = <id>;
   ```

4. On the service, run Module Commands → “Suspend”, then click “Refresh from Sign.net”.
5. Look at the service's Sign.net fields and the addon's Dashboard, and, as the test client, at the service in
   the client area.
6. Click “Unlink (keeps the portal)”, then “Link existing portal”. The service's Domain still holds p12's
   address.
7. Terminate p12.

- [ ] In step 2, “Refresh from Sign.net” succeeds: moving a service keeps the order it came from. “Owner” still
  names the test client, with “This is not the client's email address. Only the owner can hand the portal to
  someone else, on the portal's Organisation page.” under it, which goes once the service is moved back.
- [ ] In step 4, both are refused with “The Sign.net portal p12.qa1.example.com (tenant <id>) was made for a WHMCS
  service since deleted, and WHMCS has given that service's id, #<id>, to this newer service. Nothing was done to
  the portal. To give this service a portal of its own, click "Unlink (keeps the portal)", then run Create. To
  manage p12.qa1.example.com again, unlink it here, then use "Link existing portal" on the service it belongs
  to.”, and the console still shows p12 active.
- [ ] In step 5:
  - “Sign.net portal” reads “Unavailable:”, then the same message;
  - the Dashboard lists “WHMCS service deleted, portal still live” against “#<id>”, with “WHMCS has given the
    deleted service's id to a newer service, which leaves this portal (tenant <id>) alone. Click "Unlink (keeps the
    portal)" on service #<id>. Then delete the portal in your Sign.net console, link it to another service, or
    import it on the Portals tab.”;
  - the client area shows “Unavailable”, and not p12's address;
  - the activity log has one entry for these pages, however often they are opened within an hour: “Sign.net: the
    service page could not show the portal of service #<id>:”, then the same message.
- [ ] In step 6, both succeed. The service's Sign.net fields show p12 again, and the Dashboard no longer lists it.
- [ ] Step 7 deletes p12.

**G10 · normal · Terminating an order whose Create was never answered**

An answer is lost when the connection to Sign.net breaks while it makes a portal. That cannot be arranged by hand,
so this case changes what the plugin recorded for a service, which looks the same to it.

1. Order and pay QA Starter on `p16.qa1.example.com`, and note the service's id.
2. In WHMCS's database, run:

   ```sql
   UPDATE mod_signnet_services SET tenant_id = NULL, state = 'pending', attempt_state = 'unknown',
     attempt_at = created_at WHERE service_id = <id>;
   ```

3. On the addon's Portals tab, click “Import existing portals”. Then, on the service, run “Terminate”, click “Allow
   deletion” and run “Terminate” again.
4. In WHMCS's database, run:

   ```sql
   UPDATE mod_signnet_services SET tenant_id = NULL, state = 'pending', attempt_state = 'unknown',
     attempt_at = 1, last_attempt_at = 1 WHERE service_id = <id>;
   ```

5. On the service, run “Terminate”.

- [ ] In step 3:
  - the list has no “Import” beside p16, but “Service #<id> of <client> (#<id>) may have made this portal: Sign.net
    never answered its Create. Run Create on that service again. If it made the portal, that links the two.”;
  - the first Terminate finds the portal and is refused with G1's message, “Not deleted: …”; the service's
    Sign.net fields show p16 again, and the activity log has “Sign.net: service #<id> linked to the portal
    p16.qa1.example.com. Its provisioning call went unanswered, and this portal fits that call: …”;
  - the second deletes p16.
- [ ] Step 5 succeeds, the console lists no new portal, and the activity log has “Sign.net: the unanswered
  provisioning call of service #<id> made no portal, so there was none to delete.”

**G11 · normal · Deleting an order whose Create was never answered**

1. Order and pay QA Starter on `p17.qa1.example.com`, and note the service's id.
2. Run the statement of G10's step 4 for this service.
3. Delete the service in WHMCS, then open Addons → Sign.net Reseller → Dashboard.
4. On the console's Accounts list, click “Deprovision” on p17, and confirm. Open the Dashboard again.
5. As the test client, order QA Starter on `p17.qa1.example.com` again. Terminate it when it is made.

- [ ] After step 3, the activity log has “Sign.net: WHMCS service #<id> was deleted, but Sign.net never answered the
  call that was to make its portal p17.qa1.example.com, so that portal may exist. Open Addons > Sign.net Reseller:
  the dashboard lists it if it does.”
- [ ] In step 3, the Dashboard lists “WHMCS service deleted, portal may exist” against “#<id> (deleted)”, with
  “Sign.net never answered the call that was to make its portal. It has a portal on that address which no service
  manages (tenant <id>): delete it in your Sign.net console, link it to another service, or import it on the Portals
  tab.”
- [ ] In step 4, the Dashboard no longer lists it.
- [ ] In step 5, checkout accepts the address, and the new portal is made.

**G12 · normal · A deleted service's id, when neither service has an order**

A service that a database import or a script added may have no order. The plugin tells such services apart by their
registration date, so this case takes the order off a service and changes its registration date, which looks the
same to it.

1. Order and pay QA Starter on `p18.qa1.example.com`, and note the service's id.
2. In WHMCS's database, run:

   ```sql
   UPDATE tblhosting SET orderid = 0 WHERE id = <id>;
   UPDATE mod_signnet_services SET order_id = 0 WHERE service_id = <id>;
   ```

3. Set the service's Registration Date a week back and save. Click “Refresh from Sign.net”.
4. Empty the service's Username, set its Registration Date back another week, and save. Click “Refresh from
   Sign.net” again, and look at the addon's Dashboard.
5. Put p18's tenant id, which the message of step 4 gives, in the service's Username and save. Click “Refresh from
   Sign.net”, then terminate p18.

- [ ] In step 3, the refresh succeeds: the service's Username still names its portal.
- [ ] In step 4, the refresh is refused with G9's message, for p18. It ends “If #<id> is still the same service and
  only its registration date was changed, put the tenant id in its Username and save it instead.” The Dashboard
  lists “WHMCS service deleted, portal still live” against “#<id>”, and its text ends the same.
- [ ] In step 5, both succeed.

**G13 · normal · A cancellation request older than the service**

WHMCS may still hold the cancellation request of a deleted service when it gives its id to a new one. The plugin
counts only a request made on or after the service's registration date, so this case moves that date past the
request, which looks the same to it.

1. Order and pay QA Starter on `p19.qa1.example.com`. As the client, request its cancellation, choosing Immediate.
2. Set the service's Registration Date to tomorrow and save. Run the cron as in G6.
3. Set the Registration Date back and save. Run “Terminate” from the admin area.

- [ ] After step 2, p19 still exists, and the module's answer to the cron's Terminate, in WHMCS's module queue,
  starts “Not deleted:”.
- [ ] Step 3 deletes p19.

**G14 · normal · A service WHMCS has finished billing**

1. Order and pay QA Starter on `p21.qa1.example.com`.
2. On its service page, set Status to “Completed” and save.
3. Open Addons → Sign.net Reseller → Dashboard.
4. As the test client, open the service.
5. Run Module Commands → “Terminate”, after “Allow deletion”.

- [ ] After step 2, the service's “Needs attention” says “WHMCS shows this service Completed, so it will not
  invoice the client for it again, but the portal still exists and you are still billed for its package.”
- [ ] After step 3, “Needs attention” lists “Completed in WHMCS, live in Sign.net”, with “WHMCS will not invoice
  the client for this service again, and you are still billed for its package. To go on billing the client, set the
  product's Recurring Cycles Limit to 0, then the service back to Active. To end the portal, click "Allow deletion" on
  the service, then run Terminate within an hour.”
- [ ] In step 4 the portal reads “DNS pending” with its DNS record, as for an Active service.
- [ ] Step 5 deletes the portal, and the Dashboard no longer lists the service.

**G15 · high · Cancelling the order of a live portal**

1. Set QA Starter's “Automated termination” to “Never”. Order and pay it on `p22.qa1.example.com`.
2. Open that order in Orders and click “Cancel Order”, then confirm. Note the status the order and the service then
   have.
3. Set the setting to “Always”. Order and pay QA Starter on `p23.qa1.example.com`, then cancel that order too.
4. Set the setting back to “Only after a cancellation request”. Terminate p22, after “Allow deletion”.

- [ ] After step 2, p22 still exists in the console. WHMCS shows the module's answer, which starts “Not deleted:”.
- [ ] After step 3, p23 is gone from the console, and nobody was asked to confirm deleting a portal.
- [ ] Step 4 deletes p22.

**G16 · high · An old cancellation request, and a new portal**

1. On the service whose portal G6 deleted, run “Create”. Its address is free again, because p04's domain was never
   connected.
2. Run “Terminate”.
3. Run the cron as in G6.
4. As the client, open the service and try to request its cancellation again, choosing End of Billing Period. If WHMCS
   does not offer it, void the old request in the admin area, with its X under Clients → Cancellation Requests, and
   try again.
5. Click “Allow deletion”, then run “Terminate”.

- [ ] Step 1 makes a new portal on p04.qa1.example.com, and the service is Active.
- [ ] Step 2 is refused with “Not deleted: deleting a portal is permanent, and this product does it only after the
  client asks to cancel. This service has no cancellation request made after <date>, when its last portal was
  deleted. To delete the portal anyway, click "Allow deletion", then run Terminate within an hour.”, where <date> is
  the day of G6.
- [ ] After step 3 the console still lists p04.
- [ ] In step 4, write down whether the client could ask again while the old request was there. WHMCS's documentation
  does not say.
- [ ] Step 5 deletes p04.

**G17 · normal · A service moved to a product of another kind**

1. Create a product “QA Hosting” by hand in your product group, with no module and a Monthly price of 5.00.
2. Order and pay QA Starter on `p38.qa1.example.com`. On its service's page, change the product to QA Hosting, set
   Server to “None” if it still names your Sign.net server, and save. Open Addons → Sign.net Reseller → Dashboard.
3. On the service, set Status to “Cancelled” and save. Open the Dashboard again.
4. On a service of the test client without a portal (add an unpaid QA Starter order if you need one), set Username
   to the tenant id the Dashboard gives, save, and click “Link existing portal”. Open the Dashboard again.
5. Terminate p38. Delete the service of step 2, then QA Hosting.

- [ ] After step 2, “Needs attention” lists “WHMCS service not on a Sign.net product, portal still live”, with “The
  service still has this portal (tenant <id>), and you are billed for its package, but the service's product gives it
  none of the buttons that manage a portal. Move the service to a product that sells one of your packages, or delete
  the portal in your Sign.net console.”
- [ ] After step 3, it says “Delete the portal (tenant <id>) in your Sign.net console, link it to another service, or
  import it on the Portals tab.” instead.
- [ ] Step 4 succeeds, and the Dashboard no longer lists the service of step 2. In the activity log, the entry that
  says the service was linked ends “Service #<id> no longer has it.”, with the id of the service of step 2.
- [ ] Step 5 deletes p38.

### H. The allowance

**H1 · critical · An order over the allowance is held**

1. Note Documents' “Remaining” on the Dashboard. Call it R.
2. Create a package `QA1-HUGE` “QA Huge” (Monthly, 1.00) with Documents set to R + 100. Leave Seats,
   Templates and Notarisations blank.
3. Create its WHMCS product with the server group from A2 and “Hold them for approval”.
4. As the client, order it on `p06.qa1.example.com` and pay.

- [ ] The service stays Pending. Its Create answered “[signnet:held] Held: this goes past your Sign.net
  allowance (documents: <R + 100> needed, <R> left (100 over, billed in bundles of <n>)). Approve it on the
  service with "Approve over-allowance & retry", or ask Sign.net to raise your allowance.” WHMCS's module queue
  shows this too. It reads “not billed” in place of the bundles when that is what the Dashboard says.
- [ ] The Dashboard lists “Order held: it would go over your Sign.net allowance”, with the shortfall and
  “Approve going over the allowance from the service's module commands, or free up allowance first.”
- [ ] Nothing was made: the console has no p06, and no welcome email was sent.

**H2 · critical · Approve it**

On the held service, click “Approve over-allowance & retry”.

- [ ] It succeeds. The service is Active, and the console lists p06 with QA Huge.
- [ ] WHMCS's welcome email “Your portal has been set up” arrives.
- [ ] Documents on the Dashboard shows “Over-allocated by 100”.

**H3 · high · Deleting frees the allowance**

On the p06 service, click “Allow deletion”, then run “Terminate”.

- [ ] Documents' “Remaining” returns to R, and the over-allocation flag is gone.

**H4 · normal · Confirming automatically**

1. Set QA Huge's “Orders over the allowance” to “Confirm automatically”.
2. Order and pay it on `p07.qa1.example.com`.
3. Terminate p07, and set the setting back.

- [ ] In step 2, the service goes Active with no hold, and the activity log has “Sign.net: Confirmed past your
  Sign.net allowance: documents: <R + 100> needed, <R> left (100 over, …) (service #<id>)”.

**H5 · high · A swap held for approval leaves the portal as it was**

1. As the test client, order QA Starter on `p09.qa1.example.com` with “5 extra seats” set to 1, and pay.
2. On its service, change the product to QA Huge and save. Run “Change Package”.
3. Click “Refresh from Sign.net”.
4. Terminate p09.

- [ ] Step 2 answers “[signnet:held] Held: this goes past your Sign.net allowance (documents: <R + 100> needed,
  <R> left (100 over, …)). Approve it on the service with "Approve over-allowance & retry", or ask Sign.net to
  raise your allowance. The portal keeps QA1-START as it is meanwhile.”
- [ ] The activity log has “Sign.net: service #<id> held over the allowance. The portal keeps QA1-START as it is
  meanwhile.”, and the module log has no “DELETE” call: the portal's package was never ended.
- [ ] After step 3, “Package” still reads “QA Starter (QA1-START)”, with “Add-ons: QA1-SEATS × 1”.
- [ ] After step 4, Documents' “Remaining” is R again.

**H6 · high · An approval covers one run**

1. As the test client, order QA Starter on `p10.qa1.example.com` and pay.
2. On its service, change the product to QA Huge and save. Run “Change Package”.
3. On the addon's Packages page, click “Archive” on QA1-HUGE.
4. On the service, click “Approve over-allowance & retry”.
5. Click “Activate” on QA1-HUGE. On the service, run “Change Package” again.
6. Click “Refresh from Sign.net”.
7. Terminate p10.

- [ ] Step 2 is held, with the same message as H5's step 2.
- [ ] Step 4 answers “The package QA1-HUGE is archived in Sign.net.”
- [ ] Step 5 is held again, with the same message: the run in step 4 used the approval up, although it failed.
- [ ] After step 6, “Package” still reads “QA Starter (QA1-START)”.
- [ ] After step 7, Documents' “Remaining” is R again.

**H7 · high · The last of the allowance can be sold**

1. Note Seats' “Remaining” on the Dashboard. Call it S.
2. Create two packages, `QA1-LAST1` “QA Last 1” and `QA1-LAST2` “QA Last 2” (Monthly, 1.00), each with Seats set
   to S and the rest left blank, and a WHMCS product for each with “Hold them for approval”.
3. As the test client, order QA Last 1 on `p13.qa1.example.com` and pay.
4. On its service, change the product to QA Last 2 and save. Run “Change Package”.
5. Terminate p13.

- [ ] In step 3 the service goes Active with no hold, and Seats' “Remaining” is 0 with “None left” at the end of
  its row, though the portal's owner has a seat already.
- [ ] Step 4 succeeds, and “Refresh from Sign.net” then shows “QA Last 2 (QA1-LAST2)”.
- [ ] After step 5, Seats' “Remaining” is S again.

**H8 · high · An approval covers only what it was given for**

1. As the test client, order QA Huge on `p14.qa1.example.com` and pay. It is held, as in H1.
2. On the addon's Packages page, edit QA1-HUGE and raise Documents by 50.
3. On the service, click “Approve over-allowance & retry”.
4. Click it again.
5. Terminate p14, and set QA1-HUGE's Documents back.

- [ ] Step 3 answers “[signnet:held] Held: …”, with “150 over” where step 1 had “100 over”, and nothing was
  made.
- [ ] Step 4 succeeds, and the service is Active.

**H9 · normal · A held order that fails, and is then cancelled**

1. As the test client, order QA Huge on `p15.qa1.example.com` and pay. It is held, as in H1.
2. On its service page, empty “Portal address”, check that Domain is blank, and save. Run “Create”, and open
   Addons → Sign.net Reseller → Dashboard.
3. On the service page, set Status to “Cancelled” and save. Open the Dashboard again.

- [ ] After step 1, the service page's “Needs attention” and the Dashboard both say that the order is held.
- [ ] Step 2 answers “Enter the portal address, for example sign.example.com.” “Needs attention” says so too, and
  so does the Dashboard, under “Provisioning failed”. It no longer lists the order as held.
- [ ] After step 3, the service page has no “Needs attention” any more, and the Dashboard no longer lists the
  service.

**H10 · normal · Linking a held order to a portal you have**

1. As the test client, order QA Huge on `p24.qa1.example.com` and pay. It is held, as in H1.
2. In the console, provision `p24.qa1.example.com` with QA Starter under “Starts on”, as in F1.
3. On the service, set Domain to `p24.qa1.example.com`, save, and click “Link existing portal”.
4. Terminate p24.

- [ ] After step 1, the Dashboard lists “Order held: it would go over your Sign.net allowance”.
- [ ] After step 3, “Package” reads “QA Starter (QA1-START)”, and the Dashboard no longer says that the order is
  held. It lists “Pending in WHMCS, live in Sign.net” instead.
- [ ] Step 4 deletes p24.

### I. Logs and safety

**I1 · high · No secrets in the module log**

Open System Logs → Module Log, and search it for the part of the full key after its last underscore (the
secret).

- [ ] Nothing matches.
- [ ] The entries are named like “POST /api/v1/auth/token [<id>]”, then “GET /console/dashboard [<id>]” after
  each new token, and, for a new portal, “POST /console/reseller.qa1.example.com/reseller/private-labels
  [<id>]”.
- [ ] Wherever `api_key`, `access_token`, `confirmationKey` or `key` appears, its value reads `****`, and no
  entry holds an Authorization header.

**I2 · normal · The addon's forms need a fresh token**

1. Open Packages → “New package” and fill it in.
2. In another tab, sign out of the WHMCS admin area and back in.
3. Submit the first tab's form.

- [ ] WHMCS refuses the form, and no package is created.

**I3 · normal · Deactivating keeps the portals' links**

1. Go to System Settings → Addon Modules → Sign.net Reseller → Deactivate.
2. Activate it again.

- [ ] Deactivating says “Sign.net Reseller is deactivated. Its portal links and data are kept. If you activate it
  again, check its settings: WHMCS may not have kept them.”
- [ ] After activating, the services keep their Sign.net fields (G1's still reads “Deleted”).
- [ ] Note whether the settings from A5 are still there. That is up to WHMCS, which does not document it. If they are
  gone, set them again.

**I4 · normal · When Sign.net cannot be reached**

1. Order and pay QA Starter on `p20.qa1.example.com`, and note the service's id.
2. In the server from A2, change the Hostname to `192.0.2.1`, an address where nothing answers. Click “Test
   Connection”, then save.
3. A minute later, open the service as the test client, and reload the page twice.
4. Open the service in the admin area.
5. Open the addon's Dashboard.
6. Put the server's Hostname back and save. On the service, click “Refresh from Sign.net”, then terminate p20.

- [ ] In step 2, Test Connection says “Could not reach Sign.net: …” within ten seconds.
- [ ] In step 3, the page opens within ten seconds, and each reload at once. It says “We could not load your
  portal's details right now. Please try again later.” It shows Status “Unavailable”, and p20's address as
  plain text.
- [ ] The activity log has one entry for step 3: “Sign.net: the client area could not show the portal of service
  #<id>: Could not reach Sign.net: …”.
- [ ] In step 4, “Sign.net portal” still links to the address, and “Portal status” reads “Unavailable” with the
  same reason.
- [ ] In step 5, the page opens within ten seconds, and says “Could not reach Sign.net: …” in place of the
  allowance.
- [ ] In step 6, both succeed.

**I5 · normal · The server module's folder is missing**

1. Move the folder `modules/servers/signnet/` out of WHMCS.
2. Open the shop's home page and the admin area's home page.
3. Open Addons → Sign.net Reseller, then System Settings → Addon Modules.
4. Put the folder back, and open Addons → Sign.net Reseller again.

- [ ] In step 2, both pages open.
- [ ] In step 3, the addon's page and its description in Addon Modules both say “Sign.net Reseller cannot run: the
  folder modules/servers/signnet is missing or incomplete. Upload it again from the plugin's zip file. To remove
  the plugin instead, deactivate this addon (System Settings > Addon Modules), then delete the folder
  modules/addons/signnet_reseller.”
- [ ] After step 4, the addon opens its Dashboard, and the settings from A5 are kept.

### J. Usage, and charging for it

**J1 · critical · What a portal has used**

1. Create the package `QA1-MINI` with the values from [Test data](#test-data), then a WHMCS product from it, as B6
   does. Keep “Usage” on “Not shown to customers”.
2. As the test client, order and pay QA Mini on `p25.qa1-dns.example.com`. Create its DNS record, and once it
   resolves click “Check again”.
3. Open the link in Sign.net's email to set the owner's password, sign in to the portal, and send one document to
   yourself to sign. Leave it unsigned: once a document is signed, Sign.net notarises it.
4. In the admin area, open the service and click “Refresh from Sign.net”.

- [ ] “Usage” has the columns “Item”, “Used”, “In the package”, “Carried over” and “Left”. Documents reads 1, 2, 0
  and 1; Seats 1, 2, nothing and 1; Templates 0, 1, nothing and 1. Notarisations ends in “From your allowance”.
- [ ] Under it: “Documents and notarisations are counted from <date> and start again on <date>; seats and templates
  are those in use now. Read from Sign.net <date and time> UTC.” The first date is the Dashboard's “This cycle
  began on”.
- [ ] As the client, “Your package: QA Mini” lists “Documents: 2”, “Seats: 2” and “Templates: 1”, and nothing about
  what was used.

**J2 · high · Customers see it when the product says so**

1. On QA Mini's Module Settings tab, set “Usage” to “Shown to customers” and save. As the client, reload the page.
2. Send a second document from the portal, and leave it unsigned too. Click “Refresh from Sign.net” a minute later,
   and reload the client's page.

- [ ] After step 1, “Your package: QA Mini” lists “Documents: 1 of 2 used”, “Seats: 1 of 2 used” and “Templates: 0 of
  1 used”, each with a bar. Notarisations is not listed: the package gives none, and none was used.
- [ ] Under the list: “Documents and notarisations are counted from <date> and start again on <date>. These figures
  are updated about once an hour.” The dates are written in WHMCS's Client Date Format.
- [ ] After step 2, Documents reads “2 of 2 used” with “Running low”, followed by “Need more? Please contact us.” If
  you let QA Mini be upgraded, on its Upgrades tab, it links to “Change your package” instead.

**J3 · critical · WHMCS bills what goes past the package**

1. On QA Mini's Module Settings tab, set “Usage” to “Shown to customers, and extra use counted for charging”, and
   save. Then toggle “Extra documents” and “Extra seats” to On. For each, click “Configure Pricing”, choose “Per
   Unit”, enter 1.00 for documents and 2.00 for seats, and click “Save”. Click “Save Changes”.
2. Check that “Enable Metric Usage Invoicing” is ticked, on the Invoices tab of System Settings → General Settings.
3. On the service, click “Refresh from Sign.net”. Counting starts here.
4. Send a third document from the portal, unsigned like the others. In the console, open the portal from the
   Accounts list and add two people to it, so that it has three seats of its two.
5. A minute later, click “Refresh from Sign.net” again, then “Refresh Now” beside WHMCS's metrics.
6. Set the service's Next Due Date to today, save, and run WHMCS's cron, or wait for its daily run. Pay the invoice
   it makes.

- [ ] In step 1, the tab lists four metrics: “Extra documents”, “Extra notarisations”, “Extra seats” and “Extra
  templates”.
- [ ] After step 5, “Usage” reads “1 past the package” for Documents and for Seats, and “Metric Statistics” shows 1
  for Extra documents and for Extra seats, and 0 for the other two.
- [ ] The client's page shows “Documents: 3 of 2 used” and “Seats: 3 of 2 used”, each with “1 over”.
- [ ] The Dashboard's “Portals that may need more” lists the portal under “Running low”, with “Documents: 1 past the 2
  it can use” and “Seats: 1 past the 2 it can use”.
- [ ] The invoice step 6 makes has one Extra seats at 2.00 beside the product's price. Extra documents is not on it
  yet: WHMCS invoices a month once it is over. Until then its “Unbilled Usage” holds the charge.

**J4 · normal · Use from before counting is never charged**

1. On QA Mini, set “Usage” to “Shown to customers”, save, and click “Refresh from Sign.net” on the service, then
   “Refresh Now”.
2. Send a fourth document. Set “Usage” back to “Shown to customers, and extra use counted for charging”, save, and
   a minute later click “Refresh from Sign.net”, then “Refresh Now”.
3. Send a fifth document, and a minute later click both again.

- [ ] After step 1, all four metrics read 0, although “Usage” says “1 past the package” for Documents and for Seats.
- [ ] After step 2, Extra documents reads 0, although “Usage” says “2 past the package”. Extra seats reads 1 again.
- [ ] After step 3, Extra documents reads 1.

**J5 · high · The last invoice**

1. Order and pay QA Mini on `p26.qa1.example.com`. In the console, add two people to its portal.
2. Click “Refresh from Sign.net” on its service, then run “Terminate”. Leave “Refresh Now” alone.
3. Click “Allow deletion”, then run “Terminate” again.

- [ ] Step 2 is refused with “Not deleted: …”, and WHMCS makes no invoice.
- [ ] After step 3, WHMCS invoices the client for one Extra seats, which it had not billed yet.

**J6 · high · A portal that moves to another client's service**

1. On p25's service, copy the Username, its tenant id. Note what “Unbilled Usage” holds, then click “Unlink (keeps
   the portal)”.
2. Add an order of QA Mini for a second client, and do not accept it. On its service, set the status to Active and
   Username to p25's tenant id, empty Domain, save, then click “Link existing portal”.
3. Click “Refresh from Sign.net”, then “Refresh Now”.
4. Send a sixth document from the portal, unsigned like the others, and a minute later click both again.
5. Click “Unlink (keeps the portal)” there, and link the portal to its first service in the same way. Delete the
   second client's order.

- [ ] After step 3, “Usage” says “3 past the package” for Documents, but Extra documents reads 0 and “Unbilled Usage”
  holds none: the second client does not pay for what the first one used. Extra seats reads 1.
- [ ] After step 4, Extra documents reads 1.

**J7 · high · A portal deleted in the console**

1. Order and pay QA Mini on `p26.qa1.example.com` again, whose first portal J5 deleted. In the console, add two people
   to the new portal. Click “Refresh from Sign.net” on its service, then “Refresh Now”.
2. On the console's Accounts list, click “Deprovision” on p26, and confirm. Click “Refresh from Sign.net”.
3. Run `php -q <path to>/crons/cron.php do --TenantUsageMetrics`, and reload the service. Then run “Terminate”.

- [ ] After step 1, “Metric Statistics” shows 1 for Extra seats.
- [ ] After step 3 it shows 0, although the service was still Active.

### K. The people on a portal

All on p25, whose service stays Active from J. Use aliases of the second mailbox for the people you add.

**K1 · high · The portals you manage**

Open Addons → Sign.net Reseller → Portals.

- [ ] It lists each live portal WHMCS manages, with its client, its service's id and status, and what it has used of
  its package, such as “Seats: 3 of 2” with “1 past the package” for p25. A deleted or unlinked portal is not there.

**K2 · critical · Add a person**

1. On the p25 service, click “People” beside “Manage the portal”. Remove the two people J3 added.
2. Under “Add a person”, add “First name” `Zoë "Z"`, “Last name” `O'Hara & Co` and an alias, then click “Add”.
3. Click “Email a set-password link” beside them until it is refused. The sixth click at the latest is.

- [ ] Step 1 opens the Portals tab at p25. It says “People on this portal: <n>. Seats in its package: 2.” The owner has
  no “Remove” button. “Remove” asks “Remove <address> from this portal? They can no longer sign in. What they signed
  and sent stays.”, then says “<address> was removed, and can no longer sign in. What they signed and sent stays on
  the portal.”
- [ ] Step 2 says “<address> was added, and is sent an email with a link to set a password.” The list shows them as
  `Zoë "Z" O'Hara & Co`, “Member”, and so does the console. The email comes from the portal's name, and its link
  opens the portal.
- [ ] In step 3, a click that is not refused says “<address> is sent another email with a link to set a password. The
  link works for a day.” The refusal reads “Sign.net limits how often a person is sent the set-password email. Try
  again in <n> minutes. …”
- [ ] The activity log has “Sign.net: <address> added to the portal p25.qa1-dns.example.com (service #<id>).”

**K3 · high · Paste a list**

1. Under “Add several people”, paste these lines, with two more aliases in place of the addresses, and click “Check
   the list”:

   ```
   Cy, O'Brien, cy@example.com
   Di; Yu; di@example.com
   No address here
   Ed, Goh, ed@example
   ```

2. Click “Cancel”, then paste and check the same list again, and click “Add”.
3. Add the same list once more.

- [ ] Step 1 shows “Add these 2 people?” with both names and addresses. Above it, “These lines are left out. Each needs
  a first name, a last name, both at most 50 characters, and an email address:” names “No address here” and “Ed, Goh,
  ed@example”. Nobody is added yet.
- [ ] Step 2 says “2 people were added, and are each sent an email with a link to set a password.” The portal now has
  more people than seats: from here you may go past them.
- [ ] Step 3 says “2 people are on the portal already.”

**K4 · critical · Customers manage their own people**

1. As the client, open p25's service.
2. On QA Mini's Module Settings tab, set “People on the portal” to “Customers can add people while they have seats
   free”, and save. Reload the client's page, then click “People”.
3. Remove everyone but the owner. Then add one person, and look at the page again.
4. Set the product to “Customers can add any number of people”, save, and add another person.

- [ ] In step 1, the page does not offer People.
- [ ] In step 2, the page has “People” under “Manage your portal here”. It opens in place of the Overview, and lists
  the same people as K2's page. It offers no way to make an administrator.
- [ ] While every seat is taken, it says “Your package has no seats free. Contact us to add more people.” in place of
  the forms.
- [ ] In step 3, the forms come back once a seat is free, and go again once it is taken.
- [ ] In step 4, the page says “You can add more: each person past your package is an extra seat, which you may be
  charged for.”, and the person is added.
- [ ] The activity log names p25 and the address for each change, as it does for yours.

**K5 · high · Who may open it**

1. As the client, open User Management and invite a second user, with an alias, who may view products but not manage
   them. Accept the invitation, sign in as that user and open p25's service.
2. Open the address of the People page itself: `clientarea.php?action=productdetails&id=<id>&customAction=people`.
3. As the client, let that user manage products too. Reload both as them.
4. As an administrator, open the client in WHMCS and use “Login as Owner”. Open p25's People page there, and add
   someone.

- [ ] In step 1, “Manage your portal here” is not there.
- [ ] Step 2 shows the Overview.
- [ ] In step 3, both show People. WHMCS's API calls the permission `manageproducts`: note what WHMCS calls it on
  this page.
- [ ] Step 4 works. Write down who the activity log says added them.

**K6 · normal · A form from an earlier session is refused**

1. As the client, open p25's People page and fill in “Add a person”.
2. In another tab, sign out and in again. Submit the first tab's form.

- [ ] It says “This page had been open too long, so nothing was changed. Try again.”, and nobody is added.

**K7 · high · Administrators, and people who come back**

1. On p25's People page in the admin area, add an alias with “Make them an administrator of the portal” ticked. Do the
   same for somebody who is on the portal already.
2. Remove a member, then add them again under another name.

- [ ] Step 1 says of the first “<address> is one of the portal's administrators.”, and of the second “<address> was on
  the portal already, and is now one of its administrators.” Both are listed as “Administrator” and have no “Remove”
  button.
- [ ] The activity log has “Sign.net: <address> added as an administrator to the portal p25.qa1-dns.example.com (service
  #<id>).” for the first, and the same with “made an administrator of” for the second.
- [ ] Step 2 says “<address> is back on the portal, under the name they had there before. They are not sent an email: if
  they have no password yet, email them a link to set one.” The list shows the earlier name, and no email arrives.

**K8 · normal · Before the address works, and while suspended**

1. Order and pay QA Mini on `p27.qa1.example.com`, and leave its DNS alone.
2. Open its service as the client, then its “People” page from the admin area. Terminate p27.
3. Suspend p25 and open its “People” page from the admin area. Then unsuspend it.

- [ ] In step 2, the client's page does not offer People, because the link in a new person's email would not open.
  Yours does, and warns: “The portal's address did not work when it was last checked. Until it does, the link in the
  email a new person gets does not open.”
- [ ] In step 3 the page warns: “The service is suspended, so nobody can sign in to the portal until you unsuspend
  it.”

### L. Colours and logos

All on p25, whose service stays Active from J.

**L1 · critical · Change how a portal looks**

1. On the p25 service, click “Colours and logos” beside “Manage the portal”.
2. Choose a PNG as the “Header and footer logo” and an SVG as the “Sign-in page logo”, then click “Upload”.
3. Set “Primary” to `#8a1c1c` with its colour picker, then click “Save colours”.
4. Set “Accent” to `red` and click “Save colours”.
5. Upload a text file renamed to `logo.png`, then a photo of more than 1 MB.

- [ ] Step 1 shows the logos and colours the portal has now, and the service page lists “Logos” as “Not uploaded”.
- [ ] Step 2 says “The logos were saved. A browser that showed the old ones lately may go on showing them for a few
  hours.” Both show on the page at once, and on the portal in a new private window: one in its header, the other where
  people sign in.
- [ ] Step 3 says “The colours were saved. The portal may take up to 5 minutes to show them.”, and it does.
- [ ] Step 4 sends nothing: your browser asks for “A colour in hex, such as #1976d2”, and what you typed stays.
- [ ] Step 5 changes nothing either: “A logo must be a PNG, JPEG, GIF or SVG image, so nothing was changed.”, then “A
  logo can be at most 1 MB, so nothing was changed.” If your PHP takes only smaller requests (`post_max_size`), the
  second reads “That was too large for this server to receive, so nothing was changed. A logo can be at most 1 MB.”
- [ ] The service page no longer lists “Logos”.

**L2 · high · Customers change it themselves**

1. On QA Mini's Module Settings tab, set “Colours and logos” to “Customers can change them”, and save.
2. As the client, open p25's service, click “Colours and logos”, and change a colour and a logo.

- [ ] The page opens in place of the Overview and shows what L1 left. It says of the colour what it says in L1, and of
  the logo “The logo was saved. A browser that showed the old one lately may go on showing it for a few hours.”
- [ ] The activity log has “Sign.net: the colours of the portal p25.qa1-dns.example.com (service #<id>) were changed.”,
  and one like it for the logos.

**L3 · high · New portals start with your logos**

1. In System Settings → Addon Modules → Sign.net Reseller → Configure, set “New portals' logos” to `not an address`,
   save, and open the Dashboard.
2. Set it to `p25.qa1-dns.example.com` and save. Order and pay QA Mini on `p28.qa1.example.com`, and open “Colours
   and logos” on its service. Terminate p28, and leave the setting blank again.

- [ ] In step 1, “Needs attention” lists “Addon setting "New portals' logos" is not valid”, with “It must be the
  address of a portal, such as sign.example.com. It is ignored until it is fixed under System Settings > Addon
  Modules.”
- [ ] In step 2, p28 has p25's logos, and its service page does not list “Logos”.

**L4 · normal · Where new owners ask for help**

1. On the Portals tab, click “Where new owners ask for help”. Enter an address of yours and `https://help.example.com`,
   and click “Save”.
2. Order and pay QA Mini on `p29.qa1.example.com`, and read the email Sign.net sends its owner. Terminate it.
3. Enter `http://help.example.com` as the web page and save. Then clear both fields and save.

- [ ] Step 1 says “Saved. New owners are told of it from now on.”
- [ ] Step 3 says “The web page must start with https://, so nothing was saved.”, then “Saved. New owners are given no
  contact from now on.”
- [ ] The owner's email names both.

### M. Your customers' language

**M1 · critical · Customers read your words**

1. Add these lines at the end of `lang/overrides/french.php` in the WHMCS folder, above the `?>` if it ends with one,
   and save it as UTF-8. If the file is not there, make it, with `<?php` as its first line, and its folder too if that
   is missing.

   ```php
   $_LANG['signnet_overview_status'] = "État :";
   $_LANG['signnet_state_dns_pending'] = "DNS en attente";
   $_LANG['signnet_dns_check_again'] = "Vérifier à nouveau";
   $_LANG['signnet_dns_check_later'] = "Patientez une minute & réessayez.";
   $_LANG['signnet_people_title'] = "Personnes sur :portal";
   $_LANG['signnet_people_remove_question'] = "Retirer :email de votre portail ?";
   $_LANG['signnet_checkout_address_taken'] = "L'adresse :address est déjà prise. Choisissez-en une autre.";
   ```

   In the same way, add `$_LANG['signnet_overview_open'] = "Go to your portal";` to `lang/overrides/english.php`.

2. As the client, order and pay QA Mini on `p30.qa1.example.com`, and leave its DNS alone.
3. Open its service, with `&language=french` added to the page's address. Click “Vérifier à nouveau” twice within a
   minute.
4. Open p25's service, then its “People” page. Click “Remove” beside someone, and cancel.
5. Add QA Mini to the cart with Portal address `p30.qa1.example.com`, and complete the order. Empty the cart.
6. Open p25's service with `&language=german` added to the page's address, then with `&language=english`.
7. In the admin area, open p25's “People” page. Terminate p30.

- [ ] In step 3, the page says “État : DNS en attente”. What you did not translate is in English: “Point your domain at
  your portal”, for one. The second click is answered “Patientez une minute & réessayez.”, after words of WHMCS's
  own.
- [ ] In step 4, the page is headed “Personnes sur <the portal's name>”, and your browser asks “Retirer <address> de
  votre portail ?”.
- [ ] Step 5 is refused: “L'adresse p30.qa1.example.com est déjà prise. Choisissez-en une autre.”
- [ ] In step 6, everything the plugin says is in English, both times. The second page has a “Go to your portal” button.
  Note what the first page calls it: “Open portal”, or your words.
- [ ] Your own page in step 7 is in English.
- [ ] No page shows a word that starts with `signnet_`.

**M2 · high · The order form in the customer's language**

1. Tick “Dynamic Field Translations” (System Settings → General Settings → Localisation) and save. On QA Mini's Custom
   Fields tab, click “Translate” beside the name of “Portal address”, enter `Portal address|Adresse du portail` for
   French, and save. Do the same for “Portal name”, with `Portal name|Nom du portail`, and for the product's own name on
   its Details tab, with `Portail QA`.
2. On its Module Settings tab, choose “Automatically setup the product as soon as an order is placed”, and save. WHMCS
   then makes the portal while the client is there, in the client's language.
3. As the client, open p25's service with `&language=french` added to the page's address. Then order QA Mini, first on
   the address `acme`, which checkout refuses, then on `p31.qa1.example.com`, with the portal name `Démo`.
4. Translate the name of “Portal name” once more, as `Nom du portail` alone. Order QA Mini again, on
   `p32.qa1.example.com`, with the portal name `Démo`.
5. Open p25's service with `&language=english`, so that the client reads English again. Terminate p31 and p32, and put
   the settings of steps 1 and 2 back.

- [ ] The order form asks for “Adresse du portail” and “Nom du portail”, in steps 3 and 4 alike.
- [ ] What checkout says about `acme` starts with “Portail QA: ”, the product's name in French.
- [ ] In step 3 the portal is made at once, on p31.qa1.example.com, and the console calls it “Démo”.
- [ ] Note what the console calls the portal of step 4. If it is “Démo”, WHMCS gives the module a field under its own
  name, however it is translated. If it is the client's company or name, it gives it under the translated name: then the
  `Portal address|` that INSTALL.md asks for is what keeps such an order from failing once it is paid.

### On WHMCS 8.13

1. On the WHMCS 8.13 install, do the [In WHMCS](#in-whmcs) setup steps.
2. Run every **critical** case again, in order, with the next run number: codes `QA2-…`, and addresses
   `p01.qa2-dns.example.com`, `p25.qa2-dns.example.com`, `p06.qa2.example.com`, `p30.qa2.example.com` and
   `p33.qa2.example.com`. The same test reseller and full key can be used.
   - First archive the first run's packages and add-ons, on the addon's Packages and Add-ons pages of the WHMCS that run
     used. This run's have the same names, and the console lists them by name and price only.
   - Add four cases the critical ones rely on: A5 step 2 (for C9's colour), B7 (for B9's second product), E3 (for
     G1's figures) and J2 step 2 (for J3's).
   - Run B10 too: it checks how WHMCS 8.13's order form shows an add-on's name. Run M2 too, on `p31.qa2.example.com` and
     `p32.qa2.example.com`: it checks how WHMCS 8.13 names a translated field to the module.
   - Portals of the first run that are still live are on F9's import list too. Leave them alone.
   - Run F10, on `p34.qa2.example.com`, and F11 too, with “Continuous Invoice Generation” ticked on the Invoices tab
     of System Settings → General Settings: WHMCS then invoices by another date, which an import sets too. Untick it
     afterwards.
   - C8 and J1 each need their DNS record.
   - Run H3 right after H2: J1's order needs the allowance it frees.
3. Finish with [Cleaning up](#cleaning-up).

## What this run proves

Beyond the plugin's own behaviour, the run checks the WHMCS behaviours the plugin assumes. If a case below
fails, the assumption is probably what broke.

| The plugin assumes | Checked by |
|---|---|
| Running Create through `localAPI('ModuleCreate')` sends the welcome email | H2 |
| `ClientAreaAllowedFunctions` takes the label => function form | C7 and C8: “Check again” runs |
| Custom fields reach the module HTML-encoded, so it decodes them | C5 and C9: the typed `&amp;` survives. If WHMCS does not encode, it arrives as `&`. |
| WHMCS keeps configurable option names HTML-encoded, and its order form and cart print them as stored | B10: the name shows exactly as typed. If WHMCS escaped what it prints, it would show `&lt;i&gt;` and `&amp;amp;`. |
| Cart custom fields are keyed by field id | C1: the typed address is the one checked |
| WHMCS keeps no value in `tblproducts.servertype` for a product with no module | B7: the list offers QA Pro |
| `check_token('WHMCS.admin.default')` refuses a stale token | I2 |
| The columns of `tblcustomfields`, `tblemailtemplates`, `tblproductconfig*` and `tblpricing` | A1 (the template), B6 and B7 (fields and pricing), B9 (the option group) |
| `tblhosting.packageid` names the service's product, which keeps its Sign.net package in `tblproducts.configoption1` | E8 step 4: the Dashboard sees that p01 holds another package than its product sells |
| `-1.00` marks a billing cycle a product does not offer | B6: only Monthly is offered |
| The service page runs its module commands through `clientsservices.php` in the admin area, where WHMCS defines `ADMINAREA`, and the module queue, the cron and a payment run them from elsewhere | D6: only step 6, on the service's page, lifts the suspension |
| WHMCS's module queue lists a Terminate the module refused, and its “Retry” runs the module's Terminate again | G7 step 3: it is refused again |
| WHMCS keeps a product's payment type in `tblproducts.paytype`: `recurring`, `onetime` or `free` | B14 step 3: each add-on offers the right products |
| WHMCS keeps whether a product is retired in `tblproducts.retired`, 1 or 0 | B16: the warning goes when QA Pro is retired |
| WHMCS keeps the reason it suspended a service for in `tblhosting.suspendreason`, as it passed it to the module | D9 step 3: the Dashboard does not list the service |
| Moving a service to another client keeps its `tblhosting.orderid` | G9 step 2: the refresh succeeds |
| `AddOrder` makes no invoice and sends the client nothing when it is told so, and leaves the order and its service Pending | F9: the client has no new invoice or email, and the order could be accepted |
| `UpdateClientProduct` makes a service Active without running the module or emailing the client | F9: no call in the module log changed the portal, WHMCS's activity log does not say that it ran Create, and the client has no new email |
| `AcceptOrder`, told not to set the service up or email the client, runs no Create and sends no email | F9: WHMCS's activity log does not say that it ran Create, and the client has no new email |
| `ModuleCustom` runs the module's “Link existing portal” | F9: the service's Sign.net fields show p33 |
| WHMCS invoices by `tblhosting.nextduedate`, and by `tblhosting.nextinvoicedate` with “Continuous Invoice Generation” on | F11, on WHMCS 9.1 and on WHMCS 8.13 |
| `UpdateClientProduct` takes a configurable option's quantity as `optionid` and `qty`, and works out the price again when it is told to | F10: two units, 29.00 |
| `GetClients` finds a name WHMCS keeps HTML-encoded, when it is asked for the name as typed and as encoded | F12: `O'Hara` finds both clients |
| WHMCS keeps what a customer enters in a product's custom field in `tblcustomfieldsvalues`, by field and service | F12 step 3: the unpaid order keeps p35 from being imported |
| `AddOrder` takes a retired product and a hidden one, and a free one without a billing cycle | F13 steps 1 and 3 |
| `hasPermission()` of WHMCS's `Admin` class knows a permission by the name Administrator Roles gives it | F9 opens the page, and F13 step 4 is refused |
| WHMCS runs the hook `AfterCronJob` each time its cron runs | F7 step 4: the Dashboard follows without the service being opened |
| What the hook `ClientAreaPageProductDetails` answers replaces the page's own variables | C7: no Username or Server Name |
| WHMCS passes the add-on's id, as `addonId`, when it runs the module for a product add-on | E10 step 3: each command is refused |
| A module command is given the service's Username and Domain as the database holds them, also once the plugin has changed them | F4: after step 1 empties Username, steps 2, 3 and 5 find each portal by its address in Domain |
| WHMCS keeps a service's Registration Date in `tblhosting.regdate` | G12 step 4: the refresh is refused |
| “Cancel Order” runs the module's Terminate for an active service, and leaves the portal alone when it is refused | G15 steps 2 and 3 |
| WHMCS keeps the day of a cancellation request in `tblcancelrequests.date` | G6: the cron deletes p04 the day it was ordered. G13 step 2: it leaves p19 alone |
| WHMCS keeps a cancellation request after it has acted on it | G16: p04's next portal is left alone |
| WHMCS keeps an addon's settings while its configuration names none | I5: the settings from A5 are kept |
| WHMCS finds a service's usage by its Username, the portal's tenant id | J3 step 5: “Metric Statistics” shows p25's |
| WHMCS bills a monthly metric by the calendar month | J3 step 6 |
| WHMCS asks once more what a portal used when its service ends, and bills what it had not, but not when the module refuses to end it | J5 |
| WHMCS bills a client only for what a portal used on that client's service | J6 step 3 |
| WHMCS charges for the last number of seats and templates it was given, so it must be given 0 once the portal is gone | J7 step 3 |
| `customAction` in the service's address reaches the module, which answers a page in place of the Overview | K4 and L2 |
| `generate_token('plain')` gives the client area's own token, which each session has its own of | K4: the forms work. K6: an earlier session's does not |
| `GetUserPermissions` names `manageproducts` for a user who may manage products | K5 step 3 |
| WHMCS passes on uploaded files in the client area and on an addon's page | L1 and L2 |
| `fromMySQLDate()` writes a date in the Client Date Format when asked for customers | J2 |
| `Lang::trans()` gives a module's page, its client-area command and `ShoppingCartValidateCheckout` the texts of `lang/overrides`, in the language the page is shown in | M1 steps 3 to 6 |
| For a text in no language file, it answers the text's name, or nothing | M1 steps 3 and 6: the plugin's own English shows |
| WHMCS prints a client-area command's answer as HTML | M1 step 3: the `&` reads right, and not as `&amp;` |
| WHMCS gives the module a field with a translated name under what stands before the `\|`, or under the whole of it | M2 step 3 |

It also checks what the plugin assumes of Sign.net's reseller console, which it calls with the API key:

| The plugin assumes | Checked by |
|---|---|
| A key learns its reseller's console address (its primary host) only from `GET /console/dashboard` | A2, and I1: the log shows that call after each new token |
| The same answer names Sign.net's own domain, which no portal's address may be under | C14 |
| A deleted portal answers `404 ACCOUNT_GONE` and leaves the reseller's list | G4: “Portal status” reads “Deleted” |
| Deleting a portal frees its address when the domain was never connected, and only then | G3 and G4 step 5 |
| A taken address answers `HOST_TAKEN` | F1: “…is already in use on Sign.net…” |
| A package that gives no notarisations leaves the portal notarising from the reseller's own allowance | C7: no Notarisations line |
| Unassigning a package ends its add-ons, and they can be attached again straight away | E3: QA1-SEATS is there on the new package |

The run cannot settle three assumptions, and it does not need to:

- **Whether WHMCS stores a dropdown setting's key or its label.** The plugin reads either. G7 and H4 check
  that a setting changed on WHMCS's Module Settings form takes effect.
- **Whether WHMCS gives the Sign.net package dropdown the product's server.** When it does not, the plugin
  uses the addon's Sign.net server. With a single server, as here, both give the same list.
- **Whether WHMCS checks an order from its API as it checks a customer's.** The plugin's own checkout rules let an
  import's order through: F10 imports a portal whose address they would refuse a customer.

Nor can it show a portal whose owner Sign.net could not email, because nothing in WHMCS can cause that. Create
still succeeds then, and until “Resend owner invite” does too, the service page's “Needs attention” and the
Dashboard's “The owner was not emailed” ask for it. The automated tests cover it.

Nor can it show an import that stops once WHMCS has made the order. The page then names the order and the service, and
the Dashboard lists the service under “Import not finished”. If the import cannot tell which service WHMCS made, the page
and the activity log say how to find it instead. Once that order is cancelled, the portal can be imported again. The
automated tests cover that too.

## Reporting a failure

Report each failure with the
[bug report form](https://github.com/sign-net/Sign-Reseller-WHMCS-Plugin/issues/new?template=bug_report.yml), noting:

- the case id, WHMCS version and PHP version;
- the exact message, including any “(request <id>)” at its end, which finds the call in the module log;
- the module log entries around it. The key and tokens are masked (I1), but read them before you share them.

## Cleaning up

- Terminate every test portal still live: click “Allow deletion” on its service, then run “Terminate”.
- Archive the QA packages and add-ons. They count towards the 100 whether or not they are archived.
- Delete WHMCS test services only after their portals are gone (G5 shows why).
- Take section M's lines out of `french.php` and `english.php` in `lang/overrides`.
- Keep the test reseller for the next run, with the next run number.
