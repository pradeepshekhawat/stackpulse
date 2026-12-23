# StackPulse: Health Score, Closure Alerts & Safer Alternatives

A WordPress plugin that scores the health of every installed plugin, warns you when one is closed or abandoned on WordPress.org, and suggests maintained alternatives.

[![Version on WordPress.org](https://img.shields.io/wordpress/plugin/v/stackpulse?label=version&color=2271b1)](https://wordpress.org/plugins/stackpulse/)
[![Tested WordPress version](https://img.shields.io/wordpress/plugin/tested/stackpulse?color=2271b1)](https://wordpress.org/plugins/stackpulse/)
[![Required PHP version](https://img.shields.io/wordpress/plugin/required-php/stackpulse?color=2271b1)](https://wordpress.org/plugins/stackpulse/)
[![CI](https://github.com/pradeepshekhawat/stackpulse/actions/workflows/ci.yml/badge.svg)](https://github.com/pradeepshekhawat/stackpulse/actions/workflows/ci.yml)

[**Download from WordPress.org**](https://wordpress.org/plugins/stackpulse/) ·
[Support](https://wordpress.org/support/plugin/stackpulse/) ·
[Leave a review](https://wordpress.org/support/plugin/stackpulse/reviews/)

## Features

- **Plugins screen:** a 0-100 health score and a clear label (Healthy, Aging, Abandoned, Closed, Unknown) for every plugin, plus warning rows with a suggested replacement.
- **Add Plugins screen:** a score on every search result, with a breakdown of how many points each check took off.
- **Site Health report:** overall score and grade, 30-day trend, inactive plugin clean-up, CSV export and a print layout.
- **Alerts:** email when a plugin is closed or becomes abandoned, and an optional weekly summary.
- **Multisite** support and a **WP-CLI** command: `wp stackpulse check`.

## Screenshots

The plugins shown are made-up examples.

### Health scores on the Plugins screen

![Plugins screen with a health score next to every plugin and a stack health summary above the list](.github/images/screenshot-1.png)

### Warnings for closed and abandoned plugins

![Warning rows under an abandoned and a closed plugin, each with a suggested replacement](.github/images/screenshot-2.png)

### Scores before you install

![Add Plugins search results with health scores, one opened to show how many points each check took off](.github/images/screenshot-4.png)

### Full report in Site Health

![StackPulse report with overall score, 30-day trend, key findings and a table of all plugins](.github/images/screenshot-3.png)

### Settings

![StackPulse settings for WordPress.org checks, check frequency, emails and ignored plugins](.github/images/screenshot-5.png)

## Requirements

- WordPress 6.5 or later
- PHP 7.4 or later

## Installation

1. In your dashboard, go to **Plugins > Add New Plugin** and search for **StackPulse**.
2. Click **Install Now**, then **Activate**.
3. Open **Tools > Site Health > StackPulse** and click **Allow and check now** to run the first check.

To install from GitHub instead, copy this repository's files into `wp-content/plugins/stackpulse` and activate it.

## Privacy

StackPulse reads plugin data from the public WordPress.org Plugins API. Nothing is sent until an administrator clicks **Allow and check now**, and it can be turned off again in Settings. It sends plugin slugs, plus the name and tags of closed or abandoned plugins to find alternatives. It does not send your site URL or settings. See [readme.txt](readme.txt) for details.

## Changelog

See [CHANGELOG.md](CHANGELOG.md) for every release.

## License

GPLv2 or later. See [LICENSE](LICENSE).
