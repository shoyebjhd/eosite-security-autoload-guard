=== Autoload Sentinel ===
Contributors: abdullahalshoyeb
Tags: autoload, wp_options, database cleanup, transient cleaner, site health
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.3.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Visual wp_options autoload bloat profiler, vendor chart, safe autoload toggle, expired transient & post revision cleaner, cron monitor & hardener.

== Description ==

**Autoload Sentinel** gives WordPress engineers and store owners instant visibility into `wp_options` autoload bloat, stale transients, database revisions, WP-Cron queues, and runtime security hardening — with zero upsell banners and zero frontend impact.

### Key Features

* **Visual Health Score Ring & Vendor Breakdown Chart:** Pinpoints which plugins (WooCommerce, Elementor, SEO suites, or orphaned transients) consume autoload memory on every page load across WordPress 6.6–7.1 (`yes`, `on`, `auto`, `auto-on`).
* **Interactive Payload Inspector:** Inspect any option's serialized or JSON payload safely before modifying autoload flags.
* **Safe 1-Click Autoload Toggle & Undo Rollback:** Switch bloated non-critical options to `off` while core options (`active_plugins`, `rewrite_rules`, `cron`, `siteurl`, `home`) stay locked behind a safeguard whitelist.
* **Expired Transient, Post Revision & Auto-Draft Cleaner:** Reclaim database size safely in one click alongside an overdue WP-Cron schedule monitor.
* **Essential Security Hardening:** Disable XML-RPC, block `?author=N` & guest `/wp/v2/users` enumeration, hide generator tags, and emit HTTP security headers.

== Installation ==

1. Upload `autoload-sentinel.zip` via **Plugins -> Add New -> Upload Plugin** and activate.
2. Open **Tools -> Autoload Sentinel** to inspect autoloaded memory and clean stale bloat.

== Frequently Asked Questions ==

= Can toggling autoload break core WordPress functionality? =
Critical WordPress core keys (`active_plugins`, `cron`, `rewrite_rules`, `siteurl`, `home`, roles) are locked behind a whitelist. Every toggle is recorded with a 1-click Undo button.

= Does Autoload Sentinel support WordPress 6.6 through 7.1 autoload values? =
Yes. Queries measure both legacy (`yes`) and modern WordPress (`on`, `auto`, `auto-on`) autoload flags accurately.

== Screenshots ==

1. Autoload Sentinel Studio with DB Health ring, KB footprint bar, and Vendor chart.
2. Options Inspector with Payload Viewer and 1-click Set Off + Undo log.
3. WP-Cron schedule queue & Runtime Hardening settings.

== Changelog ==

= 2.3.1 =
* Added WordPress.org i18n translator context comments and cleaned up asent_autoload_undo_log inside uninstall.php.

= 2.3.0 =
* Added 1-click Purge Expired WooCommerce Sessions cleanup action alongside Transients & Revisions tools.

= 2.2.0 =
* Added WP-Admin mobile & tablet responsiveness (`<= 782px`), full-width mobile option filter, and grid overflow protection.

= 2.1.0 =
* Added 1-click Purge Revisions & Auto-Drafts database cleanup directly from hero actions alongside Expired Transients cleaner.

= 2.0.0 =
* Visual Studio dashboard with SVG health ring, vendor breakdown bar, Payload Inspector, Undo log, and WordPress 7.1 compatibility.
