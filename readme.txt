=== StackPulse – Health Score, Closure Alerts & Safer Alternatives ===
Contributors: robustdecoders, pradeepshekhawat
Tags: plugin health, security, abandoned plugins, site health, maintenance
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Know which of your plugins are closed, abandoned or out of date, and see maintained alternatives.

== Description ==

Almost half of the plugins on WordPress.org have not been updated in two years, and closed plugins stay installed on live sites. Most owners only find out by accident.

StackPulse checks every installed plugin against WordPress.org and tells you, in plain words, which ones need attention.

= On the Plugins screen =

* **Health score (0–100)** next to every plugin name, based on its last update, the WordPress version it was tested with, its rating and whether an update is waiting.
* **Clear labels:** Healthy, Aging, Abandoned, Closed, Unknown.
* **Stack health summary** above the list: overall score, grade A–F and counts per status.
* **Warning row** under every closed or abandoned plugin, with a maintained replacement and a one-click details and install link.

= Before you install =

* **A StackPulse score on every Add Plugins search result**, so you can spot an abandoned plugin before it reaches your site. Open the details to see what cost it points.

= Full report in Site Health =

* A **StackPulse tab under Tools → Site Health** with the stack score, a 30-day trend, key findings, needs-attention cards and a table of every plugin.
* **Inactive plugin clean-up:** see every inactive plugin and delete the ones you no longer use (WordPress asks you to confirm first).
* **Print or save as PDF**, and **export to CSV** for client reports.
* **Snooze** a plugin's warnings for 30 days when you already plan to replace it.

= Alerts =

* **Email alert** when a plugin is closed or becomes abandoned.
* **Optional weekly summary email**, even when nothing changed.
* **Dashboard widget** and a **Site Health test** on the Status tab.

= For agencies and developers =

* **Multisite:** network-activate it; the network Plugins screen shows the scores and the main site holds the report.
* **WP-CLI:** `wp stackpulse check` with table, CSV, JSON or YAML output.

== External services ==

StackPulse uses the public WordPress.org Plugins API (https://api.wordpress.org/plugins/info/1.2/) to read each installed plugin's update date, tested-up-to version, rating, tags and closure status, and to find alternatives that share a tag.

It sends the slug (folder name) of each installed plugin, unless the plugin declares another update source or you ignore it in Settings. For closed and abandoned plugins it also sends the plugin name and tags, to search for alternatives. This happens during the scheduled check (daily by default), when you click "Scan now" and when you run the WP-CLI command. No personal data, site URL or settings are sent.

Scores on the Add Plugins screen use the search results WordPress already loads, so they make no extra requests.

WordPress.org privacy policy: https://wordpress.org/about/privacy/

== Installation ==

1. Install and activate the plugin (network-activate it on multisite).
2. The first check runs in the background within a minute.
3. Open Tools → Site Health → StackPulse (or Tools → StackPulse) for the full report and settings.

== Frequently Asked Questions ==

= Why is a plugin marked "Unknown"? =

It is not listed on WordPress.org. Premium, custom and removed plugins show as Unknown and are left out of the stack score.

= Does it slow down my site? =

No. Checks run in the background through WP-Cron and results are cached. Nothing runs on the front end.

= Does StackPulse delete or update plugins by itself? =

No. It links to WordPress's own delete and update screens, and WordPress asks you to confirm.

= What is the difference between ignoring and snoozing? =

Ignoring removes a plugin from StackPulse until you turn it back on in Settings. Snoozing hides its warnings and emails for 30 days, then they return if the problem is still there.

= Does it work on multisite? =

Yes. Network-activate it. Network admins see scores on the network Plugins screen, and the full report is on the main site's Site Health screen.

== Screenshots ==

1. Health scores next to every plugin, with a stack health summary above the list.
2. Warning row under a closed plugin, with a maintained replacement.
3. The full report in Tools → Site Health → StackPulse.
4. StackPulse scores on Add Plugins search results.
5. Settings: check frequency, emails and ignored plugins.

== Changelog ==

= 1.0.0 =
* First public release.
* Health score, status labels and stack health grade.
* Health column, summary strip and warning rows on the Plugins screen.
* Scores on Add Plugins search results.
* Full report in a Site Health tab, with 30-day trend, CSV export and print layout.
* Pending-update check, inactive plugin clean-up and 30-day snooze.
* Closure alerts, optional weekly summary email, dashboard widget, Site Health test.
* Multisite support and WP-CLI command.
