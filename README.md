![Nine Lead Relay](.wordpress-org/banner-1544x500.png)

# Nine Lead Relay for Gravity Forms and HighLevel

Send Gravity Forms entries to your HighLevel (GoHighLevel) CRM as contacts, with field mapping, tags and opportunities.

[**Install from WordPress.org →**](https://wordpress.org/plugins/nine-lead-relay/) · [Documentation](https://wpleadrelay.com/docs/)

## Features

- **Field mapping**: any form field to a standard or custom HighLevel contact field, with suggested matches
- **Formatted values**: multi-select, dropdown, date, number, currency and large text fields
- **Tags**: per form or per field, and existing contact tags are kept
- **Opportunities**: optionally create one in the pipeline and stage you choose
- **Automatic retries**: up to 3 when HighLevel is down or busy, then an email if the lead still wasn't sent
- **Submission log**: request, response and one-click retry for failed sends
- **Spam held back**: entries Gravity Forms marks as spam are only sent if you mark them "Not Spam"
- **Import and export**: move mappings between sites as JSON

## Installation

Search for **Nine Lead Relay** under **Plugins → Add New** in your WordPress admin, or upload the `nine-lead-relay` folder to `/wp-content/plugins/` and activate it.

## Setup

1. In HighLevel, go to **Settings → Private Integrations** and create an integration with these scopes: View Contacts, Edit Contacts, View Custom Fields, View Tags, View Opportunities, Edit Opportunities and (optional) View Locations.
2. In WordPress, go to **Nine Lead Relay → Settings → Connection**, paste the token and your Location ID, and click **Connect**.
3. Go to **Nine Lead Relay → Form Map**, pick a form and map its fields.

## Requirements

- WordPress 6.2+
- PHP 7.4+
- Gravity Forms 2.5+ (sold separately)
- A HighLevel account

## Contributing

Issues and pull requests are welcome. Please don't include API tokens or real contact data in an issue. Releases are published to WordPress.org from this repo; `.wordpress-org/` holds the directory icon and banners.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).

## Author

Built by [Abdullah Sajjad](https://github.com/abdullahsajjad) at [Scope Nine](https://scopenine.com).

Nine Lead Relay is an independent plugin. It is not made, endorsed or supported by HighLevel or Rocketgenius (Gravity Forms).
