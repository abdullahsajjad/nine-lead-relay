=== Nine Lead Relay for Gravity Forms and HighLevel ===
Contributors: abdullahsajjad
Tags: gravity forms, highlevel, gohighlevel, crm, leads
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.9.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Send Gravity Forms entries to your HighLevel CRM as contacts, with field mapping, tags and opportunities.

== Description ==

Nine Lead Relay sends every Gravity Forms submission to your HighLevel (GoHighLevel) CRM location. You choose which form fields go to which HighLevel contact fields, and the plugin creates or updates the contact when the form is submitted.

Nine Lead Relay is an independent plugin. It is not made, endorsed or supported by HighLevel or Rocketgenius (Gravity Forms).

**Features**

* Connect with a HighLevel Private Integration Token.
* Map Gravity Forms fields to standard and custom HighLevel contact fields, with suggested matches.
* Values are formatted for each HighLevel field type: multi-select, dropdown, date, number, currency and large text.
* Apply tags per form or per field. Existing contact tags are kept.
* Optionally create an opportunity in a pipeline and stage of your choice.
* Import and export mappings as JSON.
* Submission log with request, response and one-click retry.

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

== Changelog ==

= 1.9.0 =
* First release on WordPress.org.
* Connects with a HighLevel Private Integration Token only. OAuth and UTM tracking were removed.
* Fixed: pausing a form on the Form Map screen now saves.
* Security and coding standards improvements.
