=== Autoload Sentinel - Options & Hardening Guard ===
Contributors: abdullahalshoyeb
Tags: security, performance, database, site-health, autoload
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Zero-bloat WordPress Site Health & WP-CLI monitor tracking wp_options autoload bloat (WordPress 6.6+ compatible), XML-RPC, REST & header hardening.

== Description ==

**Autoload Sentinel - Options & Hardening Guard** adds clean, dependency-free database autoload telemetry and essential baseline security hardening to WordPress without heavy frontend overhead or dashboard bloat.

= Key Features =

* **WordPress 6.6+ Autoload Budget Monitor:** Audits `wp_options` across legacy `'yes'` and modern `'on'`, `'auto'`, and `'auto-on'` states inside **Tools -> Site Health** and **Tools -> EOSITE Guard**.
* **Top Serialized Bloat Inspector:** Surfaces the heaviest autoloaded options read-only without deleting required site data blindly.
* **Essential Security Hardening Toggles:** Disable XML-RPC & `X-Pingback`, block public `?author=N` enumeration, hide `/wp/v2/users` REST endpoint from unauthenticated requests, hide WordPress version generators, and emit clean baseline HTTP security headers (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`).
* **WP-CLI Diagnostic Support:** Run `wp eosite-guard` over SSH to inspect autoload sizes and top keys immediately.
* **Zero Tracking:** Runs 100% locally in WordPress with zero external API telemetry or forced background pings.

== Installation ==

1. Upload the `eosite-security-autoload-guard` directory to `/wp-content/plugins/`, or install the `.zip` directly inside **Plugins -> Add New**.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Visit **Tools -> EOSITE Guard** or **Tools -> Site Health** to inspect autoloaded options and hardening defaults.

== Frequently Asked Questions ==

= Does this plugin automatically delete rows from wp_options? =
No. It operates strictly read-only on `wp_options` so site owners and developers can review the heaviest autoload keys safely before pruning unused plugin entries.

= Does it work with WordPress 6.6+ autoload values? =
Yes. Queries check `'yes'`, `'on'`, `'auto'`, and `'auto-on'` simultaneously.

= Does it conflict with Wordfence, Cloudflare, or LiteSpeed Cache? =
No. All HTTP security header filters use non-overwriting emission (`replace = false`), and every toggle can be configured cleanly under **Tools -> EOSITE Guard**.

== Changelog ==

= 1.1.1 =
* WordPress.org branding & Plugin Check compliance update.

= 1.1.0 =
* Added unauthenticated `/wp/v2/users` REST endpoint protection toggle, `uninstall.php` cleanup, plugin Settings quick link, named hook callbacks, and WordPress.org Plugin Check hardening.

= 1.0.0 =
* Initial release with WordPress Site Health integration, read-only top autoload table, hardening toggles, and WP-CLI inspection command.

