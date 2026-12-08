=== EOSITE RankFlow – Technical SEO, Schema & IndexNow ===
Contributors: abdullahalshoyeb
Tags: seo audit, schema markup, internal links, redirects, indexnow
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.6.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

All-in-one technical SEO suite: Gutenberg SEO sidebar, SERP preview, bulk auditor, internal linking, JSON-LD & WooCommerce schema, 301/410 & IndexNow.

== Description ==

**EOSITE RankFlow – Technical SEO, Schema & IndexNow** brings seven essential technical SEO modules into a single zero-bloat WordPress Studio—replacing scattered single-purpose utilities with clean architecture for SERP metadata, Gutenberg editing, automated internal linking, Schema.org `@graph` structured data, 301/302/410 redirects, crawl budget hygiene, and instant IndexNow URL discovery.

Built for speed and transparency, RankFlow adds **zero frontend JavaScript**, zero marketing popups, and zero paywalled basics—making it ideal for agencies, WooCommerce stores, and organic growth teams that demand surgical control over search visibility.

### Ideal Use Cases

* **Editorial & Content Marketing Teams:** Write search-optimized titles and descriptions directly in the native **Gutenberg Block Editor SEO Sidebar** or Classic Editor SERP Preview with real-time desktop pixel width indicators (`<= 580px` title, `<= 920px` description).
* **Site Migrations & Technical Audits:** Export formula-safe RFC 4180 CSV audits, configure exact and wildcard 301/302/410 redirects with subdirectory safety, and turn logged 404 misses into permanent redirects in one click.
* **WooCommerce Product Stores:** Output clean `Product`, `Offer`, pricing, stock availability, SKU, and `AggregateRating` structured data alongside `Organization`, `WebSite`, and `BreadcrumbList` JSON-LD graphs.
* **Crawl Budget & Fast Indexing:** Keep thin RSS feeds, search result pages, and date/author archives out of search indexes with `X-Robots-Tag: noindex, follow` while automatically pinging **IndexNow** the instant new content is published.

### Key Capabilities

* **Native Gutenberg Block Editor SEO Sidebar + Classic Metabox (Enhanced in 2.5.0):** Edit custom SEO Title, Meta Description, Focus Keyword, and per-post `noindex` directly inside the Block Editor (`PluginDocumentSettingPanel`) with live character gauges and real-time SERP snippet previews backed by registered REST post meta.
* **Bulk SERP Meta Auditor & 1-Click Legacy Meta Importer:** Audit every public post and page for missing, duplicate, or truncated metadata, auto-fill empty descriptions cleanly, migrate existing SEO post meta in one click, and export RFC 4180 CSV reports with spreadsheet formula-injection protection.
* **Automated Internal Linking & Orphan Content Detector:** Map target phrases dynamically to internal URLs with configurable per-post limits while automatically skipping headings (`<h1>`–`<h6>`), existing anchors, `<pre>`/`<code>` blocks, and self-links—paired with an inbound/outbound link graph highlighting orphan pages with `0` inbound links.
* **Visual Schema.org `@graph` & WooCommerce Product Schema Builder:** Generate valid JSON-LD graphs combining `Organization`/`Person`/`LocalBusiness`, `WebSite` + `SearchAction`, `Article`/`TechArticle`/`BlogPosting`, `BreadcrumbList`, and WooCommerce `Product` + `Offer` + `AggregateRating`.
* **Subdirectory-Safe 301 / 302 / 410 Redirects & 404 Monitor:** Support exact paths and wildcard patterns (`/old-blog/*` -> `/articles/$1`) with redirect-loop guards, transient-buffered hit counters (minimizing database writes), and 1-click conversion from 404 logs to 301 rules.
* **Instant IndexNow Pinging & Crawl Budget Hygiene:** Automatically serve your virtual `/{key}.txt` verification endpoint, auto-ping IndexNow on publish, submit batch batches of up to 500 URLs, apply `X-Robots-Tag: noindex, follow` to thin archives, and verify dynamic core XML sitemaps via `wp_sitemaps_get_server()`.
* **Head Bloat Cleaner & WP-CLI Automation:** Strip XML-RPC, generator tags, emoji scripts, and optional sitewide comments, and run audits or IndexNow submissions directly from SSH or CI/CD.

### WP-CLI & REST API Reference

Run automated SEO audits or push newly deployed URLs to IndexNow from the command line:

`wp eosite-rflow audit`
`wp eosite-rflow ping https://example.com/new-guide/`
`wp eosite-rflow export-settings`

Admin REST routes live under `eosite-rflow/v1` (`/save-meta`, `/autofill-desc`, `/import-meta`, `/save-link-rule`, `/save-redirect`, `/import-redirects-csv`, `/save-schema`, `/schema-health`, `/indexnow-save`, `/indexnow-submit`, `/export-settings`, `/import-settings`), plus Gutenberg REST meta keys `_eosite_rflow_meta_title`, `_eosite_rflow_meta_desc`, `_eosite_rflow_focus_kw`, and `_eosite_rflow_noindex`.

== External services ==

This plugin connects to the **IndexNow API** (`https://api.indexnow.org/indexnow`) solely when you click **Ping IndexNow Now**, run `wp eosite-rflow ping`, or explicitly enable **Auto-ping IndexNow when posts publish**.

* **What data is sent:** Your site host, your configured IndexNow verification key URL (`/{key}.txt`), and the public canonical URLs being submitted.
* **When it is sent:** Only on explicit manual batch submission or when a public, non-passworded post is published with auto-pinging enabled.
* **Service documentation & policies:** [IndexNow Terms of Use](https://www.indexnow.org/terms) and [IndexNow Privacy Policy](https://www.indexnow.org/privacy).

== Installation ==

1. Upload the `eosite-rankflow-seo` folder to `/wp-content/plugins/` or install the ZIP via **Plugins -> Add New -> Upload Plugin**.
2. Activate the plugin and open **RankFlow SEO** in the WordPress admin sidebar.
3. Review missing or truncated metadata inside **SERP Meta Auditor** (or import existing SEO meta in one click).
4. Configure your brand identity under **Schema.org Graph**, add internal link keywords or 301/410 rules, and optionally activate **IndexNow & Crawl Budget** automation.

== Frequently Asked Questions ==

= Does RankFlow include a Gutenberg Block Editor sidebar? =
Yes. Open any post or page in the WordPress Block Editor and click the **RankFlow SEO** panel in the right document inspector to edit your SEO Title, Meta Description, Focus Keyword, and per-post `noindex` toggle with live pixel/character feedback.

= Does internal auto-linking modify my stored post content in the database? =
No. Internal links are injected dynamically on `the_content` outside HTML tags, headings, code blocks, and existing links, leaving your stored post HTML completely clean and reversible.

= Can password-protected posts ever leak into SERP audits, link graphs, or IndexNow pings? =
No. All audit queries, link graph scans, and IndexNow publish hooks strictly require `has_password => false` and check `post_password_required()`.

= Does RankFlow work alongside another active SEO plugin? =
Yes. RankFlow detects third-party SEO metadata cleanly, avoids duplicate `<head>` title/description output when another SEO suite is active, and includes a 1-click **Import Existing SEO Meta** helper if you decide to consolidate into RankFlow native mode.

= How does HTTP 410 Gone work for removed spam or discontinued pages? =
Rules configured with status `410` trigger strictly when the normalized request path matches your exact or wildcard rule, returning `HTTP 410 Gone` paired with `X-Robots-Tag: noindex, nofollow` so search engines de-index removed URLs faster.

= Does CSV export use direct filesystem writes or risk spreadsheet formula injection? =
No. As of v2.5.0, CSV export builds strict RFC 4180 output in memory with zero `fopen()` calls and neutralizes leading `=`, `+`, `-`, `@`, tab, and carriage-return characters to prevent spreadsheet formula injection.

= How does per-post noindex work? =
Enabling **Noindex this post (`noindex, follow`)** in the Gutenberg sidebar or Classic metabox hooks directly into WordPress core's `wp_robots` filter to emit `<meta name="robots" content="noindex, follow">` cleanly without duplicating robot tags.

= Does RankFlow support WordPress installs in a subdirectory? =
Yes. Redirect path matching strips the WordPress home path cleanly before evaluating exact or wildcard rules so `/blog/old-post` maps accurately on subdirectory installations.

== Screenshots ==

1. EOSITE RankFlow SEO Studio dashboard with readiness checklist, SERP Health score ring, and Bulk SERP Meta Pixel Auditor.
2. Internal Links & Orphan Content Detector showing inbound/outbound link counts and 1-click rule creation.
3. Visual Schema.org `@graph` + WooCommerce Product JSON-LD builder and live JSON preview.
4. Redirects, 404 Monitor, and IndexNow & Crawl Budget Studio tabs.

== Changelog ==

= 2.6.0 =
* Added in-memory **Redirect CSV Bulk Import** (`POST /eosite-rflow/v1/import-redirects-csv`) using `str_getcsv` + `preg_split` (zero `fopen()`), validating source paths, target URLs, self-redirect loops, and `301`/`302`/`410` codes with Studio UI upload & paste support.
* Added `Eosite_Rflow_Schema::validate_graph()` completeness scorer (`0-100%` grade + actionable checks) rendered live in the Schema.org Graph Studio tab.
* Added portable **Settings JSON Export & Import** REST endpoints (`GET /export-settings`, `POST /import-settings`), Studio UI controls, and WP-CLI `wp eosite-rflow export-settings`.

= 2.5.0 =
* Added native **Gutenberg Block Editor SEO Sidebar** (`PluginDocumentSettingPanel`) with REST-registered post meta (`_eosite_rflow_meta_title`, `_eosite_rflow_meta_desc`, `_eosite_rflow_focus_kw`, `_eosite_rflow_noindex`) and per-post `wp_robots` `noindex` enforcement.
* Refactored CSV SERP audit export to an in-memory RFC 4180 builder eliminating raw `fopen()` stream calls while maintaining formula-injection neutralization.
* Expanded readme SEO reference and verified full WordPress 7.1 + PHP 8.3 Plugin Check compliance.

= 2.4.0 =
* Unified Technical SEO & Crawl Budget suite (`eosite-rankflow-seo`) combining Bulk SERP Auditor, Internal Linker, JSON-LD Schema, 301/410 Redirects, 404 Monitor, Head Hygiene, and IndexNow.
* Fixed redirect matching logic so 410 Gone rules only trigger on explicitly matched exact or wildcard paths, and added subdirectory-safe path normalization + transient hit buffering.
* Added Live SERP Snippet Preview post metabox with Focus Keyword indicator, WooCommerce Product/Offer/Rating JSON-LD schema, 1-click legacy SEO meta importer, REST API endpoints, and WP-CLI commands.
* Enforced `has_password => false` across audits/link graphs/pings and dynamic XML sitemap detection via `wp_sitemaps_get_server()`.

= 2.1.1 =
* Hardened AJAX nonces and CSV formula-injection neutralization across all exports.

= 2.0.0 =
* Added Automated Internal Linking, Orphan Content Detector, and JSON-LD `@graph` builder.

== Upgrade Notice ==

= 2.6.0 =
Adds in-memory Redirect CSV bulk import, Schema.org completeness scoring, portable JSON settings export/import, and `wp eosite-rflow export-settings`.

= 2.5.0 =
Adds the native Gutenberg Block Editor SEO Sidebar with per-post noindex support, memory-only RFC 4180 CSV exports, and full WordPress 7.1 compatibility.
