=== Autoload Sentinel ===
Contributors: abdullahalshoyeb
Tags: database, autoload, site health, optimization, security
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Visual WordPress database autoload profiler, vendor attribution chart, payload inspector, transient cleaner, WP-Cron monitor & security hardener.

== Description ==

**Autoload Sentinel** gives engineers and store owners instant visual clarity into `wp_options` autoload bloat, expired transients, cron tasks, and essential hardening controls — zero upsell banners, zero frontend weight.

= Key Features =

* **Visual Health Score Ring & Vendor Breakdown Chart:** Identifies which plugins (WooCommerce, Elementor, SEO tools, or expired transients) consume autoload memory on every page load across WordPress 6.6–7.1 (`yes`, `on`, `auto`, `auto-on`).
* **Interactive Payload Inspector:** Inspect any option's serialized or JSON payload inside a syntax-clean preview modal before taking action.
* **Safe 1-Click Autoload Toggle & Undo Rollback:** Switch bloated non-critical options to `off` safely while core WordPress options (`active_plugins`, `rewrite_rules`, `cron`, `siteurl`, `home`) stay locked behind a safeguard whitelist.
* **Expired Transient Cleaner & WP-Cron Monitor:** Reclaim bloated transient rows safely in one click and spot overdue scheduled hooks immediately.
* **Essential Security Hardening:** Disable XML-RPC, block `?author=N` & guest `/wp/v2/users` enumeration, hide generator leaks, and emit modern HTTP security headers.

== Installation ==

1. Upload `autoload-sentinel.zip` via **Plugins -> Add New -> Upload Plugin** and activate.
2. Open **Tools -> Autoload Sentinel** to inspect autoloaded memory and hardening status.

== Frequently Asked Questions ==

= Can toggling autoload break core WordPress settings? =
Critical core options (`active_plugins`, `cron`, `rewrite_rules`, `siteurl`, `home`, roles) are locked on a safeguard whitelist and cannot be switched off. Every change is logged with a 1-click Undo button.

= Does Autoload Sentinel work with WordPress 6.6 through 7.1? =
Yes, all SQL queries inspect both legacy (`yes`) and modern (`on`, `auto`, `auto-on`) autoload values using prepared `$wpdb` queries.

== Changelog ==

= 2.0.0 =
* Visual Studio dashboard with SVG health ring and vendor storage breakdown bar.
* Added live Payload Inspector modal, safe Autoload Off toggle with Undo log, Expired Transient cleaner, WP-Cron viewer, and WordPress 7.1 compatibility.
* Fixed text-domain alignment and header compliance for WordPress.org Plugin Check.

= 1.1.1 =
* Initial public Site Health & WP-CLI release.
