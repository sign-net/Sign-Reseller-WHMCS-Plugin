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
