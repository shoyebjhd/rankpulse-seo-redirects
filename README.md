# EOSITE RankFlow – Technical SEO, Schema & IndexNow

![WordPress 6.2–7.1](https://img.shields.io/badge/WordPress-6.2%E2%80%937.1-21759b?style=flat-square)
![PHP 7.4–8.3](https://img.shields.io/badge/PHP-7.4%E2%80%938.3-777bb4?style=flat-square)
![License GPLv2+](https://img.shields.io/badge/License-GPLv2%2B-10b981?style=flat-square)
![Release v2.5.0](https://img.shields.io/badge/Release-v2.5.0-6366f1?style=flat-square)

All-in-one WordPress technical SEO suite: Gutenberg SEO sidebar, bulk meta auditor, internal linking, JSON-LD & WooCommerce schema, 301/410 & IndexNow.

- **Direct WordPress Install ZIP (v2.5.0):** [eosite-rankflow-seo.zip](https://github.com/shoyebjhd/rankpulse-seo-redirects/releases/latest/download/eosite-rankflow-seo.zip)
- **EOSITE Open-Source Hub & Companion Tools:** [https://eosite.com/open-source/#eosite-rankflow-seo](https://eosite.com/open-source/#eosite-rankflow-seo)
- **Plugin Slug / Text Domain:** `eosite-rankflow-seo`
- **Author:** [Abdullah Al Shoyeb](https://eosite.com/about/) (`@abdullahalshoyeb` / `@shoyebjhd`)

## Highlights in v2.5.0

- New in v2.5.0: Native **Gutenberg Block Editor SEO Sidebar** (`PluginDocumentSettingPanel`) with REST-registered meta keys and per-post `wp_robots` `noindex` toggle
- Refactored CSV SERP audit export to pure in-memory RFC 4180 builder with formula-injection neutralization (zero `fopen()`)
- Unifies Bulk SERP Pixel Auditor, Internal Linker & Orphan Detector, JSON-LD `@graph` + WooCommerce Product schema, wildcard 301/410 redirects, 404 monitor, and IndexNow
- WordPress 7.1 + PHP 8.3 verified: 0 PCP errors, 0 warnings

## Quick Installation

1. Download the ready-to-install ZIP from the [Latest Release](https://github.com/shoyebjhd/rankpulse-seo-redirects/releases/latest/download/eosite-rankflow-seo.zip).
2. In your WordPress Admin, open **Plugins -> Add New -> Upload Plugin**.
3. Upload `eosite-rankflow-seo.zip`, click **Install Now**, and activate.

For full documentation, FAQs, WP-CLI commands, and External Services disclosures, see [`readme.txt`](./readme.txt).

## License

Licensed under the [GNU General Public License v2 or later](https://www.gnu.org/licenses/gpl-2.0.html).
