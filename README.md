# EOSITE Autoload Profiler & DB Optimizer

![WordPress 6.2–7.1](https://img.shields.io/badge/WordPress-6.2%E2%80%937.1-21759b?style=flat-square)
![PHP 7.4–8.3](https://img.shields.io/badge/PHP-7.4%E2%80%938.3-777bb4?style=flat-square)
![License GPLv2+](https://img.shields.io/badge/License-GPLv2%2B-10b981?style=flat-square)
![Release v2.6.0](https://img.shields.io/badge/Release-v2.6.0-6366f1?style=flat-square)

Visual wp_options autoload profiler with Dashboard health widget, snapshot delta tracking, full audit JSON & blueprint export/import & WP-Cron controller.

- **Direct WordPress Install ZIP (v2.6.0):** [eosite-autoload-profiler.zip](https://github.com/shoyebjhd/eosite-security-autoload-guard/releases/latest/download/eosite-autoload-profiler.zip)
- **Try Live in Browser (WordPress Playground):** [Launch Interactive Demo](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/shoyebjhd/eosite-security-autoload-guard/main/.wordpress-org/blueprints/blueprint.json)
- **EOSITE Open-Source Hub & Companion Tools:** [https://eosite.com/open-source/#eosite-autoload-profiler](https://eosite.com/open-source/#eosite-autoload-profiler)
- **Plugin Slug / Text Domain:** `eosite-autoload-profiler`
- **Author:** [Abdullah Al Shoyeb](https://eosite.com/about/) (`@abdullahalshoyeb` / `@shoyebjhd`)

## Highlights in v2.6.0

- New in v2.6.0: **Snapshot Delta Tracking**, **Full Autoload & Cron Audit JSON Export** (`GET /eosite-apf/v1/export-audit`), **JSON Blueprint Export/Import**, and WP-CLI `alert-check`
- **EOSITE Autoload Health** WP-Admin Dashboard Widget + visual vendor breakdown bar + ARIA payload inspector modal
- WordPress 6.6+ `wp_set_option_autoload_values()` toggle with Undo history, orphan/transient cleaner, 14-day sparkline, and WP-Cron controller
- WordPress 7.1 + PHP 8.3 verified: 0 PCP errors, 0 warnings

## Quick Installation

1. Download the ready-to-install ZIP from the [Latest Release](https://github.com/shoyebjhd/eosite-security-autoload-guard/releases/latest/download/eosite-autoload-profiler.zip).
2. In your WordPress Admin, open **Plugins -> Add New -> Upload Plugin**.
3. Upload `eosite-autoload-profiler.zip`, click **Install Now**, and activate.

For full documentation, FAQs, WP-CLI commands, and External Services disclosures, see [`readme.txt`](./readme.txt).

## License

Licensed under the [GNU General Public License v2 or later](https://www.gnu.org/licenses/gpl-2.0.html).
