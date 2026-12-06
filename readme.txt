=== RankPulse ===
Contributors: abdullahalshoyeb
Tags: seo audit, redirects, 404 monitor, disable comments, meta description
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Bulk SEO title & meta description SERP pixel auditor, lightweight 301 redirect & 404 monitor, and zero-bloat Disable Comments & head cleanup suite.

== Description ==

**RankPulse** consolidates three essential technical SEO tasks into one clean, database-friendly dashboard — eliminating multiple heavy utility plugins for bulk meta editing, redirections, and WordPress bloat cleanup.

### Key Capabilities

* **Bulk SERP Meta Pixel Auditor:** Scan every public post, page, and custom post type for missing meta descriptions, duplicate SEO titles, and pixel truncation (`> 580px` title / `> 920px` description). Edit inline and save safely into **SEOPress**, **Yoast SEO**, **Rank Math**, or core meta without ever changing a URL slug.
* **Pre-Query 301 / 302 / 410 Redirect Manager:** Route exact paths or prefix wildcards (`/old-blog/* -> /articles/$1`) cleanly before heavy template rendering, complete with hit telemetry and self-redirect loop prevention.
* **Passive 404 Monitor with 1-Click Fix:** Capture broken HTML traffic hits (filtering out static asset noise automatically) and turn any 404 entry into a clean `301` redirect in one click.
* **Zero-Bloat Disable Comments & Head Cleaner:** Disable comments sitewide (admin UI, forms, post-type support, and `/wp/v2/comments` REST routes), block XML-RPC pingbacks, strip generator/RSD/WLW/shortlink tags, remove legacy emoji JS, and redirect unused RSS feeds.

== Frequently Asked Questions ==

= Does RankPulse conflict with SEOPress, Yoast SEO, or Rank Math? =
No. RankPulse automatically detects SEOPress, Yoast SEO, and Rank Math meta keys so edits inside the bulk table write straight to your active SEO plugin without conflict.

= Does disabling comments delete existing data? =
No. All existing database records remain intact while public comment forms, trackbacks, and `/wp/v2/comments` endpoints are safely suppressed.

== Screenshots ==

1. RankPulse Technical SEO Studio with SERP Meta Health ring and Missing Descriptions KPIs.
2. Bulk SERP Title & Meta Description Inline Editor with pixel width meters and CSV export.
3. 301 Redirect Manager, Wildcard Router & Live 404 Error Monitor.
4. Zero-Bloat Disable Comments & WordPress Head Cleanup switches.

== Changelog ==

= 1.0.0 =
* Initial release featuring Bulk SERP Meta Pixel Auditor, multi-provider SEO sync, wildcard 301/302/410 redirects, passive 404 monitor, CSV export, and Disable Comments hygiene toggles.
