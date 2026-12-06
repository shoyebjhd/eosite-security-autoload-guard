# EOSITE Guard — WordPress Security & Autoload Monitor (WP.org Edition)

Zero-bloat WordPress Site Health & WP-CLI plugin monitoring WordPress 6.6+ `wp_options` autoload bloat (`yes`/`on`/`auto`/`auto-on`) and lightweight perimeter hardening (XML-RPC disablement, `?author=N` enumeration block, security headers, generator cleanup).

- **Author:** [Abdullah Al Shoyeb](https://eosite.com/about/) (Principal Engineer, [EOSITE Studio](https://eosite.com/))
- **License:** GPLv2 or later (compatible with WordPress.org Plugin Directory submission)
- **MU-Plugin Single-File Edition:** [shoyebjhd/eosite-wp-security-autoload-mu](https://github.com/shoyebjhd/eosite-wp-security-autoload-mu)
- **Free External Diagnostics:** [40-Point Speed, SSL & DNS Audit](https://eosite.com/tools/speed-audit/) · [Security Headers & CSP Studio](https://eosite.com/tools/security-headers/)

## Features
- Native `Tools -> Site Health` (`site_status_tests`) tests for autoload budget (`800 KB` default threshold) & security defaults.
- Clean read-only `Tools -> EOSITE Guard` table inspecting the heaviest autoloaded `wp_options` rows.
- Configurable toggles under one non-autoloaded option (`eosite_guard_settings`).
- Built-in `wp eosite-guard` WP-CLI command.
