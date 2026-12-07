=== RankPulse ===
Contributors: abdullahalshoyeb
Tags: seo audit, internal links, schema markup, redirects, 404 monitor
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

All-in-one SEO suite: bulk SERP meta auditor, automated internal linking & orphan detector, JSON-LD Schema.org builder, 301 redirects & bloat cleaner.

== Description ==

**RankPulse** unites five high-impact technical SEO modules into one zero-bloat Studio — replacing heavy paid internal link builders, standalone Schema Pro suites, bulk meta editors, 404/redirection utilities, and comment disablers.

### Key Capabilities

* **Bulk SERP Meta Pixel Auditor + 1-Click Auto-Fill:** Audit every public post, page, and custom post type for missing meta descriptions, duplicate titles, and pixel truncation (`> 580px` / `> 920px`). Edit inline or auto-fill missing descriptions directly into **SEOPress**, **Yoast SEO**, **Rank Math**, or core meta without altering slugs.
* **Automated Internal Linking Engine & Orphan Content Detector:** Map exact keywords/phrases cleanly into internal links with configurable per-post limits while automatically skipping headings (`<h1>`–`<h6>`), existing anchors, and code blocks — plus an inbound/outbound link graph surfacing pages with `0` internal links.
* **Visual JSON-LD Schema.org `@graph` Builder:** Configure `Organization`, `Person`, or `LocalBusiness` entity graphs alongside `Article` / `TechArticle` / `BlogPosting`, `BreadcrumbList`, and `SearchAction` with live JSON-LD preview.
* **Pre-Query 301 / 302 / 410 Redirect Manager & Live 404 Monitor:** Handle exact and wildcard migrations (`/old-blog/* -> /articles/$1`) with loop protection and 1-click `404 -> 301` conversion.
* **Disable Comments & Head Hygiene:** Strip sitewide comment/trackback endpoints, XML-RPC pingbacks, generator meta tags, legacy emoji scripts, and unused RSS feeds cleanly.

== Frequently Asked Questions ==

= Does internal auto-linking modify my database post content permanently? =
No. Internal links are injected safely on read via `the_content` outside HTML tags, headings, and existing links so your stored database HTML remains 100% clean.

= Does RankPulse conflict with SEOPress, Yoast SEO, or Rank Math? =
No. Bulk metadata syncs straight into your active SEO plugin's native keys, and Schema JSON-LD output is explicitly opt-in so you never duplicate graphs.

== Changelog ==

= 2.1.1 =
* Standardized direct AJAX nonce verification across all handlers and added CSV formula-injection neutralization across all CSV exports.

= 2.1.0 =
* Added 1-click CSV export for Site Link Graph / Orphan Detector and active 301 Redirect rules alongside Bulk SERP Meta CSV export.
* Added premium studio card lift animations, zebra table row highlights, and compact checkbox styling.

= 2.0.0 =
* Added Automated Internal Linking & Orphan Content Detector (`0 inbound links`), Visual JSON-LD Schema.org `@graph` Builder, 1-Click Bulk Auto-Fill Missing Descriptions, and responsive 5-tab Studio layout.

= 1.0.0 =
* Initial release with Bulk SERP Meta Pixel Auditor, wildcard 301 redirects, passive 404 monitor, and Disable Comments hygiene toggles.
