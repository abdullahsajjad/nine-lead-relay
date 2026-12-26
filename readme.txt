=== Nine Lead Relay for Gravity Forms and HighLevel ===
Contributors: abdullahsajjad
Tags: gravity forms, highlevel, gohighlevel, ghl, crm
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.10.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Send Gravity Forms entries to HighLevel (GoHighLevel, GHL) as contacts, with custom fields, tags and opportunities.

== Description ==

Nine Lead Relay sends your Gravity Forms entries to HighLevel (also called GoHighLevel or GHL). You choose which form fields go to which HighLevel contact fields, and the plugin creates or updates the contact when the form is submitted. It connects straight to HighLevel, so you don't need Zapier or a webhook.

Custom fields, tags and opportunities are all included. There is no paid version.

[Setup guide and documentation](https://wpleadrelay.com/docs/)

Nine Lead Relay is an independent plugin. It is not made, endorsed or supported by HighLevel or Rocketgenius (Gravity Forms).

**Features**

* Connect with a HighLevel Private Integration Token.
* Map Gravity Forms fields to standard and custom HighLevel contact fields, with suggested matches.
* Values are formatted for each HighLevel field type: multi-select, dropdown, date, number, currency and large text.
* Apply tags per form or per field. Existing contact tags are kept.
* Optionally create an opportunity in a pipeline and stage of your choice.
* Import and export mappings as JSON.
* Submission log with request, response and one-click retry.
* If HighLevel is down or busy, the lead is sent again automatically, up to 3 times.
* An email when a lead still could not be sent. You choose who gets it, or turn it off.
* Entries Gravity Forms marks as spam are held back, and sent if you mark them "Not Spam".

**Requirements**

* Gravity Forms 2.5 or later (sold separately by Rocketgenius).
* A HighLevel account with access to the location you want to connect.

== Installation ==

1. Install and activate Gravity Forms.
2. Upload the `nine-lead-relay` folder to `/wp-content/plugins/`, or install the plugin from the Plugins screen.
3. Activate the plugin.
4. In HighLevel, go to **Settings → Private Integrations** and create an integration with these scopes: View Contacts, Edit Contacts, View Custom Fields, View Tags, View Opportunities, Edit Opportunities and (optional) View Locations.
5. Go to **Nine Lead Relay → Settings → Connection**, paste the token and your Location ID, and click Connect.
6. Go to **Nine Lead Relay → Form Map**, pick a form and map its fields.

== Frequently Asked Questions ==

= Do I need a paid add-on? =

No. All features are included.

= Can I map GoHighLevel custom fields? =

Yes. Custom fields from your HighLevel location appear in the field list next to the standard ones, and values are formatted for the field type.

= What happens if the contact already exists in HighLevel? =

The plugin looks for a contact with the same email, then the same phone number. If it finds one, it updates that contact and keeps its existing tags. If not, it creates a new one.

= Are spam entries sent to HighLevel? =

No. Entries that Gravity Forms marks as spam stay in WordPress. If one is a real lead, open it in Gravity Forms and mark it "Not Spam", and it is sent then.

= What happens if HighLevel rejects an entry? =

The entry is still saved in Gravity Forms, and the submission log shows the error HighLevel returned. You also get an email. Fix the cause and click Retry in the log.

= What happens if HighLevel is down when a form is submitted? =

The plugin tries again after 5 minutes, 30 minutes and 2 hours. If the third retry fails too, it stops and emails you. Retries use WP-Cron, so on a site with very little traffic they can run later than that.

A lead with no email and no phone number is a special case. If the connection breaks while it is being sent, HighLevel may already have it, and the plugin can't look it up. It is not sent again, and you get an email so you can check.

= Can one site send to several HighLevel locations? =

Not at the moment. Each WordPress site connects to one HighLevel location.

= Does the token expire? =

No. A Private Integration Token stays valid until you delete or regenerate it in HighLevel. If you edit the integration's scopes, HighLevel issues a new token, so paste the new one into Nine Lead Relay.

= What data does the plugin store on my site? =

It keeps a log of each submission it sends: the data sent to HighLevel, the response and any error. Log entries are deleted after 90 days, you can clear them at any time in the plugin settings, and everything is removed when you delete the plugin.

== External services ==

This plugin connects to the HighLevel (LeadConnector) API to send form data to your CRM. It only does this after you connect a HighLevel location in the plugin settings.

**HighLevel API** (`services.leadconnectorhq.com`)

* When a mapped form is submitted: the mapped field values (for example name, email, phone, custom fields), tags, and opportunity details are sent to create or update a contact.
* When you use the settings screens: the plugin requests your location's custom fields, tags and pipelines so you can map them.
* When you connect: your token is used to check access to your location's custom fields, tags, pipelines and name.

HighLevel terms of service: https://www.gohighlevel.com/terms-of-service
HighLevel privacy policy: https://www.gohighlevel.com/privacy-policy

== Third-party libraries ==

The admin screens use these MIT-licensed libraries, bundled in minified form:

* Tippy.js 6.3.7: https://github.com/atomiks/tippyjs
* Popper 2.11.8: https://github.com/floating-ui/floating-ui/tree/v2.x

== Screenshots ==

1. Map each Gravity Forms field to a standard or custom HighLevel field.
2. Create an opportunity in your pipeline and apply tags for each form.
3. The submission log, with one-click retry for anything that failed.
4. Connect with a HighLevel Private Integration Token.

== Changelog ==

= 1.10.0 =
* New: leads that fail because HighLevel is down, busy or slow are sent again automatically, up to 3 times.
* New: an email when a lead could not be sent, at most one an hour. Change the address or turn it off under Settings > General.
* New: the log shows when the next automatic retry is due.
* New: a lead is logged before it is sent, so it is not lost if the server stops halfway.
* Fixed: if HighLevel could not say whether a contact exists, the lead could create a second one. It now waits and tries again.
* Fixed: clicking Retry while a lead is still being sent no longer sends it twice.
* Fixed: about 1 in 240 connections saved a token the plugin could not read back, so every lead failed. Updating repairs affected sites.
* Fixed: a country name HighLevel does not know could make it refuse the whole lead. Countries are now sent as two-letter codes, and an unknown one is left out.
* Fixed: the Form Map screen no longer runs off the side on phones and tablets, and the log shows its labels on phones.

= 1.9.1 =
* Fixed: entries Gravity Forms marks as spam are no longer sent to HighLevel. Marking an entry "Not Spam" sends it.
* Fixed: the View and Retry buttons in the log are no longer cut off on smaller screens.
* Improved: clearer readme, with screenshots and a link to the documentation.

= 1.9.0 =
* First release on WordPress.org.
* Connects with a HighLevel Private Integration Token only. OAuth and UTM tracking were removed.
* Fixed: pausing a form on the Form Map screen now saves.
* Security and coding standards improvements.
