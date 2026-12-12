# StackPulse: Health Score, Closure Alerts & Safer Alternatives

A WordPress plugin that scores the health of every installed plugin, warns you when one is closed or abandoned on WordPress.org, and suggests maintained alternatives.

## Features

- **Plugins screen:** a 0-100 health score and a clear label (Healthy, Aging, Abandoned, Closed, Unknown) for every plugin, plus warning rows with a suggested replacement.
- **Add Plugins screen:** a score on every search result, with a breakdown of what cost it points.
- **Site Health report:** overall score and grade, 30-day trend, inactive plugin clean-up, CSV export and a print layout.
- **Alerts:** email when a plugin is closed or becomes abandoned, and an optional weekly summary.
- **Multisite** support and a **WP-CLI** command: `wp stackpulse check`.

## Requirements

- WordPress 6.5 or later
- PHP 7.4 or later

## Installation

1. Copy this repository's files into `wp-content/plugins/stackpulse`.
2. Activate **StackPulse** on the Plugins screen.
3. Open **Tools > Site Health > StackPulse** for the report and settings.

## Privacy

StackPulse reads plugin data from the public WordPress.org Plugins API. It sends plugin slugs, plus the name and tags of closed or abandoned plugins to find alternatives. It does not send your site URL or settings. See [readme.txt](readme.txt) for details.

## License

[GPLv2 or later](https://www.gnu.org/licenses/gpl-2.0.html)
