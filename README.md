# EOSITE Autoload Profiler & DB Optimizer

![WordPress 6.2–7.1](https://img.shields.io/badge/WordPress-6.2%E2%80%937.1-21759b?style=flat-square)
![PHP 7.4–8.3](https://img.shields.io/badge/PHP-7.4%E2%80%938.3-777bb4?style=flat-square)
![License GPLv2+](https://img.shields.io/badge/License-GPLv2%2B-10b981?style=flat-square)
![Release v2.5.0](https://img.shields.io/badge/Release-v2.5.0-6366f1?style=flat-square)

Visual wp_options autoload bloat profiler, WP Dashboard health widget, vendor chart, WordPress 6.6+ autoload toggle, DB cleaner & WP-Cron controller.

- **Direct WordPress Install ZIP (v2.5.0):** [eosite-autoload-profiler.zip](https://github.com/shoyebjhd/eosite-security-autoload-guard/releases/latest/download/eosite-autoload-profiler.zip)
- **EOSITE Open-Source Hub & Companion Tools:** [https://eosite.com/open-source/#eosite-autoload-profiler](https://eosite.com/open-source/#eosite-autoload-profiler)
- **Plugin Slug / Text Domain:** `eosite-autoload-profiler`
- **Author:** [Abdullah Al Shoyeb](https://eosite.com/about/) (`@abdullahalshoyeb` / `@shoyebjhd`)

## Highlights in v2.5.0

- New in v2.5.0: **EOSITE Autoload Health** WP-Admin Dashboard Widget displaying live autoload KB vs. budget, DB Health Score, row count, and expired transients
- Visual vendor storage breakdown, safe read-only Payload Inspector modal, WordPress 6.6+ `wp_set_option_autoload_values()` toggle with Undo history
- Safe DB Cleaner (expired transients, revisions, orphan postmeta, WC sessions), WP-Cron controller, 14-day trend sparkline, and WP-CLI commands
- WordPress 7.1 + PHP 8.3 verified: 0 PCP errors, 0 warnings

## Quick Installation

1. Download the ready-to-install ZIP from the [Latest Release](https://github.com/shoyebjhd/eosite-security-autoload-guard/releases/latest/download/eosite-autoload-profiler.zip).
2. In your WordPress Admin, open **Plugins -> Add New -> Upload Plugin**.
3. Upload `eosite-autoload-profiler.zip`, click **Install Now**, and activate.

For full documentation, FAQs, WP-CLI commands, and External Services disclosures, see [`readme.txt`](./readme.txt).

## License

Licensed under the [GNU General Public License v2 or later](https://www.gnu.org/licenses/gpl-2.0.html).
