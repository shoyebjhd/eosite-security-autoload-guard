=== EOSITE Autoload Profiler & DB Optimizer ===
Contributors: abdullahalshoyeb
Tags: autoload, wp_options, database optimization, transient cleaner, wp-cron
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 3.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Visual wp_options autoload bloat profiler, WP Dashboard health widget, vendor chart, WordPress 6.6+ autoload toggle, DB cleaner & WP-Cron controller.

== Description ==

**EOSITE Autoload Profiler & DB Optimizer** gives WordPress engineers, WooCommerce store owners, and maintenance agencies complete visibility into `wp_options` autoload bloat, orphaned database rows, and stuck WP-Cron events—with **zero frontend assets**, zero external calls, and strict core safeguards.

Every single uncached page request in WordPress loads all autoloaded rows from `wp_options` into PHP memory (`wp_load_alloptions()`). When stale plugins leave megabytes of serialized caches, logs, or expired transients marked as autoloaded, Time to First Byte (TTFB) degrades sitewide. EOSITE Autoload Profiler pinpoints the exact offending plugins and lets you safely slim `wp_options` with 1-click Undo protection.

### Ideal Use Cases

* **Slow Admin & High TTFB Diagnostics:** Immediately identify whether WooCommerce, page builders, analytics trackers, or abandoned plugins have pushed your `wp_options` autoload footprint past WordPress's 800 KB warning threshold.
* **Post-Plugin Cleanup:** Locate leftover autoloaded option keys from previously uninstalled plugins, inspect their exact payload safely in a read-only modal, and switch autoload off via WordPress 6.6+ core APIs.
* **WooCommerce & High-Churn Sites:** Reclaim database weight cleanly by purging expired transients, historical post revisions/auto-drafts, orphaned `wp_postmeta` rows, and expired WooCommerce session entries.
* **WP-Cron Debugging:** Spot overdue scheduled tasks, run critical hooks immediately on demand, and unschedule orphaned plugin crons without touching protected WordPress core jobs.

### Key Capabilities

* **WP-Admin Dashboard Health Widget (New in 2.5.0):** Monitor total autoload KB against your target budget, DB Health Score (`0–100`), active autoload row count, and expired transient backlog right on the WordPress Dashboard home screen (`EOSITE Autoload Health`).
* **Visual DB Health Ring & Plugin Vendor Breakdown:** Automatically groups the heaviest autoloaded keys by subsystem (WordPress Core, WooCommerce, SEO suites, Page Builders, Caching, Transients, Custom Plugins) across WordPress 6.6–7.1 autoload flags (`yes`, `on`, `auto`, `auto-on`).
* **Safe Read-Only Payload Inspector Modal:** Preview formatted JSON or serialized option values inside an accessible ARIA modal before deciding whether an option is safe to move off autoload.
* **WordPress 6.6+ Autoload Toggle & 1-Click Undo History:** Uses native `wp_set_option_autoload_values()` on WordPress 6.6+ (with `$wpdb->update()` fallback on older versions), permanently locks critical core options (`siteurl`, `home`, `active_plugins`, `rewrite_rules`, `cron`, `user_roles`, `template`, `stylesheet`), and records every change for instant 1-click Undo rollback.
* **Targeted Database Cleaner:** Purge expired transients (via core `delete_transient()`), trim historical post revisions & auto-drafts in safe 300-row batches, remove orphaned `wp_postmeta` rows whose parent post no longer exists, and clean expired WooCommerce sessions.
* **WP-Cron Schedule Controller:** Inspect every scheduled hook, schedule interval, overdue status, and next execution time; trigger overdue tasks immediately with **Run Now** or safely unschedule orphaned third-party hooks (WordPress core cron hooks remain locked).
* **14-Day Autoload Trend Sparkline, Site Health & Email Alerts:** Track daily autoload KB history with an inline SVG sparkline, surface budget compliance inside **Tools -> Site Health**, receive optional daily email alerts when autoload crosses your configured KB threshold, and copy diagnostic JSON snapshots.

### WP-CLI & REST API Reference

Inspect autoload footprints or purge expired transients directly via SSH or maintenance scripts:

`wp eosite-apf status`
`wp eosite-apf purge-transients`

Authenticated admin REST endpoints live under `eosite-apf/v1` (`/inspect-option`, `/toggle-autoload`, `/purge`, `/cron-action`).

### Privacy & External Services

This plugin runs **100% locally** against your WordPress database. It makes **zero external API requests** and collects or transmits **zero visitor or site telemetry**.

== Installation ==

1. Upload the `eosite-autoload-profiler` folder to `/wp-content/plugins/` or install the ZIP via **Plugins -> Add New -> Upload Plugin**.
2. Activate the plugin and open **Tools -> Autoload Profiler** (or check the **EOSITE Autoload Health** widget on your WP Dashboard).
3. Review the **Autoload Footprint by Plugin / Subsystem** bar and inspect the Top 40 heaviest autoloaded option keys.
4. Use **View Payload** to verify stale non-core keys before toggling autoload off, and clean expired transients or orphaned postmeta in the **Database Cleaner** tab.

== Frequently Asked Questions ==

= Can toggling autoload off break core WordPress functionality? =
Essential WordPress core options (`siteurl`, `home`, `blogname`, `active_plugins`, `rewrite_rules`, `cron`, `template`, `stylesheet`, `user_roles`, and active theme mods) are permanently locked from modification. Every non-core change is also recorded under **History, Trend & Alerts** for instant 1-click restoration.

= Does this plugin support WordPress 6.6–7.1 autoload values (`auto`, `on`, `off`, `auto-on`)? =
Yes. All measurement queries inspect `yes`, `on`, `auto`, and `auto-on` rows accurately, and autoload updates call WordPress core's `wp_set_option_autoload_values()` on WP 6.6+ with a safe fallback for WordPress 6.2–6.5.

= What is a healthy `wp_options` autoload size? =
WordPress Site Health flags autoload sizes above `800 KB` as a performance concern. Keeping autoloaded options under `500–800 KB` minimizes database transfer and PHP unserialization cost on every request. You can customize your budget threshold (`200–4096 KB`) under **History, Trend & Alerts**.

= Does disabling autoload delete the option or lose plugin settings? =
No. Switching an option's autoload flag to `off` simply tells WordPress not to load it automatically on every single page view; WordPress still fetches the option automatically whenever the owning plugin calls `get_option()`.

= What happens to WP-Cron events if I click Unschedule? =
Core WordPress cron hooks (`wp_version_check`, `wp_update_plugins`, `wp_update_themes`, `wp_scheduled_delete`, `wp_privacy_delete_old_export_files`, etc.) are locked against removal. Only non-core plugin hooks can be unscheduled.

= Is the Database Cleaner safe on large WooCommerce databases? =
Yes. Transient cleanup uses WordPress core `delete_transient()`, revision cleanup processes bounded 300-row batches to avoid table lock timeouts, and orphaned postmeta queries strictly match rows missing a parent `wp_posts.ID`.

= Does this plugin load any CSS or JS on my site's frontend? =
Never. All styles and scripts enqueue strictly on `tools_page_eosite-autoload-profiler` inside WP-Admin.

= Who can view the EOSITE Autoload Health dashboard widget? =
Only administrators with the `manage_options` capability see the widget and can access the REST API endpoints.

== Screenshots ==

1. EOSITE Autoload Profiler dashboard with DB Health score ring, vendor storage bar, and Top 40 autoloaded keys table.
2. Safe Payload Inspector modal showing formatted JSON/serialized option contents.
3. Database Cleaner tab for expired transients, post revisions, orphaned postmeta, and WooCommerce sessions.
4. WP-Cron Schedule Controller and 14-day autoload trend sparkline with budget alerts.

== Changelog ==

= 3.0.0 =
* Added **Database Table Size, Overhead & Orphan Plugin Table Auditor** (`SHOW TABLE STATUS` inspector via `GET /eosite-apf/v1/tables`, Studio **DB Tables & Overhead** tab, and WP-CLI `wp eosite-apf tables`).
* Added safe 1-click **`OPTIMIZE TABLE`** action (`POST /eosite-apf/v1/optimize-table`) validated strictly against the live site prefix table whitelist.

= 2.6.0 =
* Added **Snapshot Delta Indicator** (`compute_snapshot_delta()`) comparing current `wp_options` autoload KB against the previous 14-day snapshot.
* Added **Full Audit JSON Downloader** (`GET /eosite-apf/v1/export-audit`), portable **Settings Blueprint Export/Import** (`GET/POST /eosite-apf/v1/blueprint`), and WP-CLI `wp eosite-apf alert-check` & `wp eosite-apf export-audit`.

= 2.5.0 =
* Added **EOSITE Autoload Health** WP-Admin Dashboard Widget (`wp_dashboard_setup`) displaying live autoload KB vs. budget, DB Health Score, active row count, expired transients, and quick link to the Profiler Studio.
* Expanded WordPress.org SEO documentation, WP-CLI reference, and FAQs; verified full WordPress 7.1 + PHP 8.3 Plugin Check compliance.

= 2.4.0 =
* Re-architected as modular **EOSITE Autoload Profiler & DB Optimizer** (`eosite-autoload-profiler`) with unified `eosite_apf_` prefixing, REST API endpoints, and dedicated database/cron focus.
* Added WordPress 6.6+ `wp_set_option_autoload_values()` support, orphaned `wp_postmeta` cleaner, interactive WP-Cron Run Now / Unschedule actions, 14-day SVG autoload trend sparkline, and optional email budget alerts.
* Fixed stray translator comment markup in the admin template and migrated all modals/tables to accessible ARIA controls.

= 2.3.1 =
* Added Site Health budget check and WP-CLI diagnostic command.

= 2.3.0 =
* Added vendor attribution bar chart, payload inspector modal, and undo rollback log.

== Upgrade Notice ==

= 3.0.0 =
Major v3.0 release adding Database Table size & InnoDB overhead auditing, orphaned plugin table detection, and whitelisted 1-click OPTIMIZE TABLE.

= 2.6.0 =
Adds snapshot delta tracking, full autoload/cron audit JSON export, settings blueprint import/export, and WP-CLI budget alert-check commands.

= 2.5.0 =
Adds the EOSITE Autoload Health WP-Admin Dashboard Widget for at-a-glance autoload budget monitoring and full WordPress 7.1 compatibility.
