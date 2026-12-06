=== Autoload Sentinel - Options & Hardening Guard ===
Contributors: abdullahalshoyeb
Tags: security, database, autoload, site health, wp cli
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Zero-bloat Site Health & WP-CLI monitor tracking wp_options autoload bloat (WordPress 6.6+ compatible), XML-RPC, REST & HTTP headers.

== Description ==

**Autoload Sentinel** surfaces bloated autoloaded database rows and applies essential WordPress hardening without heavy dashboards, telemetry pings, or frontend bloat.

= Key Features =

* **WordPress 6.6+ Autoload Budget Monitor:** Audits `wp_options` across legacy `'yes'` and modern `'on'`, `'auto'`, and `'auto-on'` states inside **Tools -> Site Health** and **Tools -> Autoload Sentinel**.
* **Heaviest Options Inspector:** Surfaces the top 15 heaviest autoloaded option keys read-only so developers can clean orphaned plugin bloat safely.
* **Essential Security Hardening:** Disable XML-RPC & `X-Pingback`, block public `?author=N` enumeration, hide `/wp/v2/users` REST endpoint from guests, remove WP generator tags, and emit HTTP security headers.
* **WP-CLI Diagnostics:** Run `wp eosite-guard` over SSH.

== Installation ==

1. Install and activate `autoload-sentinel.zip`.
2. Visit **Tools -> Autoload Sentinel** or **Tools -> Site Health**.

== Frequently Asked Questions ==

= Does Autoload Sentinel automatically delete wp_options rows? =
No. It operates strictly read-only on `wp_options` so site owners and engineers never accidentally remove critical site settings.

= Does it work with WordPress 6.6+ and PHP 8.3? =
Yes, SQL queries target `'yes'`, `'on'`, `'auto'`, and `'auto-on'` using prepared `$wpdb` statements.

== Changelog ==

= 1.1.1 =
* Renamed to standalone brand `Autoload Sentinel`, synchronized `Contributors: abdullahalshoyeb` and clean `autoload-sentinel` text domain.

= 1.1.0 =
* Added unauthenticated `/wp/v2/users` REST endpoint protection toggle, `uninstall.php` cleanup, plugin Settings quick link, and WordPress.org Plugin Check hardening.
