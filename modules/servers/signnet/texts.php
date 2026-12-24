<?php

/**
 * What the plugin tells your customers, in English.
 *
 * To translate a text, or to say it in your own words, leave this file as it is: an update replaces it, and a mistake
 * in it leaves every page without words. Copy the text's line into WHMCS's override file for that language, such as
 * lang/overrides/french.php, and change it there. What you do not copy is shown as it is here. "Your customers'
 * language" in docs/INSTALL.md has the steps.
 *
 * Change only what stands between the double quotes. A word that starts with a colon, such as :email, stands for a
 * value: keep it as it is, wherever your sentence needs it.
 */

// The service's page: the portal

$_LANG['signnet_overview_load_failed'] = "We could not load your portal's details right now. Please try again later.";
$_LANG['signnet_overview_status'] = "Status:";
$_LANG['signnet_state_setting_up'] = "Setting up";
$_LANG['signnet_state_no_portal'] = "No portal";
$_LANG['signnet_state_dns_pending'] = "DNS pending";
$_LANG['signnet_state_active'] = "Active";
$_LANG['signnet_state_suspended'] = "Suspended";
$_LANG['signnet_state_deleted'] = "Deleted";
$_LANG['signnet_state_unavailable'] = "Unavailable";
$_LANG['signnet_overview_setting_up'] = "Your portal is being set up. We will email you when it is ready.";
$_LANG['signnet_overview_no_portal'] = "This service has no portal. If you expected one, please contact us.";
$_LANG['signnet_overview_suspended'] = "Your portal is suspended, so nobody can sign in to it. Please contact us.";
$_LANG['signnet_overview_deleted'] = "This portal has been deleted.";
$_LANG['signnet_overview_address'] = "Address:";
$_LANG['signnet_overview_open'] = "Open portal";
$_LANG['signnet_overview_organisation'] = "Colours, logos and people";
// Organisation is the name of that page of the portal, which stays in English: keep it.
$_LANG['signnet_overview_organisation_help'] = "Once signed in, the portal's administrators can change its colours and logos, and invite and remove people, on its Organisation page.";
$_LANG['signnet_overview_manage'] = "Manage your portal here";
$_LANG['signnet_overview_people'] = "People";
$_LANG['signnet_overview_branding'] = "Colours and logos";

// The service's page: DNS records. signnet_dns_none names the button signnet_dns_check_again: use the same words in
// both.

$_LANG['signnet_dns_title'] = "Point your domain at your portal";
$_LANG['signnet_dns_create'] = "Create these records with your DNS provider. Changes can take a few hours to spread.";
$_LANG['signnet_dns_none'] = "Your portal's address is not connected yet, so there are no DNS records to create. Click Check again to connect it.";
$_LANG['signnet_dns_unconfirmed_title'] = "Your portal's DNS records";
$_LANG['signnet_dns_unconfirmed'] = "We could not confirm your portal's DNS records just now.";
$_LANG['signnet_dns_still_in_place'] = "If your portal does not open, check that these records are still in place.";
$_LANG['signnet_dns_type'] = "Type";
$_LANG['signnet_dns_name'] = "Name";
$_LANG['signnet_dns_value'] = "Value";
$_LANG['signnet_dns_copy'] = "Copy";
$_LANG['signnet_dns_copied'] = "Copied";
$_LANG['signnet_dns_check_again'] = "Check again";
$_LANG['signnet_dns_check_later'] = "You can check again in a minute.";
$_LANG['signnet_dns_check_failed'] = "We could not check your portal's address right now. Please try again later.";

// The service's page: the package, and how much of it is used. :item is one of the four names below, and :covered is
// what the package gives, with what was carried over.

$_LANG['signnet_package_title'] = "Your package: :package";
$_LANG['signnet_package_item'] = ":item: :quantity";
$_LANG['signnet_package_addons'] = "Add-ons:";
$_LANG['signnet_item_documents'] = "Documents";
$_LANG['signnet_item_seats'] = "Seats";
$_LANG['signnet_item_templates'] = "Templates";
$_LANG['signnet_item_notarisations'] = "Notarisations";
$_LANG['signnet_usage_used'] = ":item: :used of :covered used";
$_LANG['signnet_usage_used_carried'] = ":item: :used of :covered used (:carried of the :covered carried over)";
$_LANG['signnet_usage_none_included'] = ":item: :used used; your package includes none";
$_LANG['signnet_usage_over'] = ":count over";
$_LANG['signnet_usage_low'] = "Running low";
$_LANG['signnet_usage_need_more'] = "Need more?";
$_LANG['signnet_usage_change_package'] = "Change your package";
$_LANG['signnet_usage_carried_ends'] = "A new package does not keep what was carried over.";
$_LANG['signnet_usage_contact'] = "Please contact us.";
$_LANG['signnet_usage_counted'] = "Documents and notarisations are counted from :start.";
$_LANG['signnet_usage_counted_until'] = "Documents and notarisations are counted from :start and start again on :renewal.";
$_LANG['signnet_usage_updated'] = "These figures are updated about once an hour.";

// The People page and the Colours and logos page

$_LANG['signnet_page_back'] = "Back to the service";
$_LANG['signnet_change_failed'] = "We could not finish that right now. Check what is shown below before you try again.";
$_LANG['signnet_change_too_large'] = "That was too large to receive, so nothing was changed. A logo can be at most 1 MB.";
$_LANG['signnet_change_page_too_old'] = "This page had been open too long, so nothing was changed. Try again.";
$_LANG['signnet_change_too_often'] = "That is a lot of changes in a minute, so nothing was changed. Wait a little, then try again.";

// The People page

$_LANG['signnet_people_title'] = "People on :portal";
$_LANG['signnet_people_load_failed'] = "We could not load the people on your portal right now. Please try again later.";
$_LANG['signnet_people_count'] = "People on your portal: :count.";
$_LANG['signnet_people_seats'] = "Seats in your package: :count.";
$_LANG['signnet_people_past_seats'] = "You can add more: each person past your package is an extra seat, which you may be charged for.";
$_LANG['signnet_people_name'] = "Name";
$_LANG['signnet_people_email'] = "Email address";
$_LANG['signnet_people_role'] = "Role";
$_LANG['signnet_role_owner'] = "Owner";
$_LANG['signnet_role_admin'] = "Administrator";
$_LANG['signnet_role_member'] = "Member";
$_LANG['signnet_people_invite'] = "Email a set-password link";
$_LANG['signnet_people_remove'] = "Remove";
$_LANG['signnet_people_remove_question'] = "Remove :email from your portal? They can no longer sign in. What they signed and sent stays.";
$_LANG['signnet_people_add_title'] = "Add a person";
$_LANG['signnet_people_first_name'] = "First name";
$_LANG['signnet_people_last_name'] = "Last name";
$_LANG['signnet_people_add'] = "Add";
$_LANG['signnet_people_add_help'] = "They are sent an email with a link to set a password.";
$_LANG['signnet_people_list_title'] = "Add several people";
// The list is read in this order in every language: first name, last name, email address.
$_LANG['signnet_people_list_label'] = "First name, last name, email address: one person on each line";
$_LANG['signnet_people_list_example'] = "Ada, Lovelace, ada@example.com";
$_LANG['signnet_people_list_help'] = "You can paste these three columns from a spreadsheet. You see the list again before anyone is added.";
$_LANG['signnet_people_list_check'] = "Check the list";
$_LANG['signnet_people_confirm_one'] = "Add this person?";
$_LANG['signnet_people_confirm_several'] = "Add these :count people?";
$_LANG['signnet_people_new_are_emailed'] = "Whoever is new is sent an email with a link to set a password.";
$_LANG['signnet_people_cancel'] = "Cancel";
$_LANG['signnet_people_full'] = "Your package has no seats free.";
$_LANG['signnet_people_upgrade'] = "Upgrade it to add more people.";
$_LANG['signnet_people_contact'] = "Contact us to add more people.";

// The People page: what became of a change. A text whose name ends in _one is about one person, and the one that ends in
// _several about more than one.

$_LANG['signnet_people_added_one'] = ":email was added, and is sent an email with a link to set a password.";
$_LANG['signnet_people_added_several'] = ":count people were added, and are each sent an email with a link to set a password.";
$_LANG['signnet_people_promoted_one'] = ":email, who has signed documents here before, was added, and is sent an email with a link to set a password.";
$_LANG['signnet_people_promoted_several'] = ":count people who have signed documents here before were added, and are each sent an email with a link to set a password.";
$_LANG['signnet_people_restored_one'] = ":email is back on the portal, under the name they had there before. They are not sent an email: if they have no password yet, email them a link to set one.";
$_LANG['signnet_people_restored_several'] = ":count people are back on the portal, under the names they had there before. They are not sent an email: email those who have no password yet a link to set one.";
$_LANG['signnet_people_made_admin_one'] = ":email was on the portal already, and is now one of its administrators.";
$_LANG['signnet_people_made_admin_several'] = ":count people were on the portal already, and are now among its administrators.";
$_LANG['signnet_people_already_one'] = ":email is on the portal already.";
$_LANG['signnet_people_already_several'] = ":count people are on the portal already.";
$_LANG['signnet_people_is_admin'] = ":email is one of the portal's administrators.";
$_LANG['signnet_people_invalid_email'] = ":email is not an email address.";
$_LANG['signnet_people_invalid_name'] = ":email needs a first and a last name, each of at most 50 characters.";
$_LANG['signnet_people_listed_twice'] = ":email was listed more than once.";
$_LANG['signnet_people_not_added'] = ":email could not be added.";
$_LANG['signnet_people_removed'] = ":email was removed, and can no longer sign in. What they signed and sent stays on the portal.";
$_LANG['signnet_people_invited'] = ":email is sent another email with a link to set a password. The link works for a day.";
$_LANG['signnet_people_left_out'] = "These lines are left out. Each needs a first name, a last name, both at most 50 characters, and an email address:";
$_LANG['signnet_people_left_out_more'] = "and :count more";
$_LANG['signnet_people_no_seats_free'] = "The package has no seats free, so nobody was added. Add seats to it, or remove someone first.";
$_LANG['signnet_people_too_few_seats'] = "These people need :needed seats and the package has :free free, so nobody was added. Add seats to it, or list fewer people.";
$_LANG['signnet_people_busy'] = "Someone else is adding people to this portal. Try again in a moment.";
$_LANG['signnet_people_gone'] = "That person is not on the portal any more.";
$_LANG['signnet_people_nobody_listed'] = "List at least one person: a first name, a last name and an email address on each line, separated by commas.";
$_LANG['signnet_people_too_many'] = "List at most :most people at a time.";
$_LANG['signnet_people_admin_stays'] = "The portal's administrators cannot be removed here.";
$_LANG['signnet_people_email_too_soon'] = "They were sent that email recently. Give it time to arrive before you send another.";

// The Colours and logos page

$_LANG['signnet_branding_title'] = "Colours and logos of :portal";
$_LANG['signnet_branding_load_failed'] = "We could not load your portal's colours and logos right now. Please try again later.";
$_LANG['signnet_branding_logos'] = "Logos";
$_LANG['signnet_branding_header_logo'] = "Header and footer logo";
$_LANG['signnet_branding_header_logo_now'] = "The logo now in the header";
$_LANG['signnet_branding_header_logo_help'] = "Shown in the top bar and the footer, at up to 270 by 90 pixels.";
$_LANG['signnet_branding_sign_in_logo'] = "Sign-in page logo";
$_LANG['signnet_branding_sign_in_logo_now'] = "The logo now on the sign-in page";
$_LANG['signnet_branding_sign_in_logo_help'] = "Shown where people sign in, at up to 500 by 500 pixels.";
$_LANG['signnet_branding_files'] = "PNG, JPEG, GIF or SVG, each at most 1 MB.";
$_LANG['signnet_branding_upload'] = "Upload";
$_LANG['signnet_branding_colours'] = "Colours";
$_LANG['signnet_branding_save_colours'] = "Save colours";
$_LANG['signnet_colour_primary'] = "Primary";
$_LANG['signnet_colour_primary_hint'] = "Buttons and key highlights";
$_LANG['signnet_colour_primary_text'] = "Text on primary";
$_LANG['signnet_colour_primary_text_hint'] = "Text on primary buttons";
$_LANG['signnet_colour_accent'] = "Accent";
$_LANG['signnet_colour_accent_hint'] = "Hover background of secondary buttons";
$_LANG['signnet_colour_accent_text'] = "Text on accent";
$_LANG['signnet_colour_accent_text_hint'] = "Text on the accent background";
$_LANG['signnet_colour_top_bar'] = "Top bar";
$_LANG['signnet_colour_top_bar_hint'] = "Background of the top navigation bar";
$_LANG['signnet_colour_footer'] = "Footer";
$_LANG['signnet_colour_footer_hint'] = "Background of the footer. Leave it empty for your portal's own design.";
$_LANG['signnet_colour_format'] = "A colour in hex, such as #1976d2";

// The Colours and logos page: what became of a change

$_LANG['signnet_branding_colours_saved'] = "The colours were saved. The portal may take up to 5 minutes to show them.";
$_LANG['signnet_branding_logo_saved'] = "The logo was saved. A browser that showed the old one lately may go on showing it for a few hours.";
$_LANG['signnet_branding_logos_saved'] = "The logos were saved. A browser that showed the old ones lately may go on showing them for a few hours.";
$_LANG['signnet_branding_nothing_changed'] = "Nothing was changed.";
// :colour is the name of the field, such as Primary, not what was typed in it.
$_LANG['signnet_branding_not_a_colour'] = ":colour is not a colour in hex, such as #1976d2, so nothing was changed.";
$_LANG['signnet_branding_no_logo'] = "Choose a logo to upload.";
$_LANG['signnet_branding_logo_too_large'] = "A logo can be at most 1 MB, so nothing was changed.";
$_LANG['signnet_branding_not_a_logo'] = "A logo must be a PNG, JPEG, GIF or SVG image, so nothing was changed.";
$_LANG['signnet_branding_not_received'] = "The logo did not arrive whole, so nothing was changed. Try again.";
$_LANG['signnet_branding_unreadable_image'] = "That image could not be read, or it is larger than 4096 by 4096 pixels, so nothing was changed. Choose another.";

// Checkout. The product's name stands before the last four, as in: Starter: Enter the portal address.

$_LANG['signnet_checkout_name_needed'] = "Your first and last name are both needed to set up your portal. Add them to your details, then check out again.";
$_LANG['signnet_checkout_address_twice'] = ":address is in your cart more than once. Each portal needs its own address.";
$_LANG['signnet_checkout_address_taken'] = ":address is already in use. Choose another portal address.";
$_LANG['signnet_checkout_own_domain'] = "Choose an address on a domain of your own, such as sign.example.com.";
$_LANG['signnet_address_missing'] = "Enter the portal address, for example sign.example.com.";
$_LANG['signnet_address_invalid'] = "':address' is not a valid portal address. Use a hostname such as sign.example.com: letters, digits and hyphens, with at least one dot.";
$_LANG['signnet_address_not_ascii'] = "':address' contains non-ASCII characters. Enter its xn-- form instead.";
