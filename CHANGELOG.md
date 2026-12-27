# CodeCart 3.0.6.1 — Build 2.7.8

- Integrate managed Google Merchant API profiles with explicit credentials and data-source selection, diagnostic actions, and bounded sync batches of 50, 100, or 200 offers. Default inventory schedule is twice daily and catalog synchronization daily.
- Preserve localized homepage canonical and alternate links when legacy header modifications are installed. Treat optional legacy Merchant taxonomy tables as optional rather than interrupting the feed.
- Update the locked Guzzle HTTP client to 8.9.1, PSR-7 to 3.8.0 and Promises to 3.3.0. Use Vite 8.4.6 in the frontend build workflow.
- Use locally bundled selected SVG language flags from Flag Icons 7.10.0 for Ukrainian, Russian, English, Danish, Polish, German and French. The browser requests only displayed flags; existing PNG images remain for compatibility.
- Support the December 2026 WebMCP ToolManager draft registration and the existing modelContext API without duplicate public catalog tools. Preserve module ownership and all existing storefront guards.
- Include updated optional theme compatibility fixes and verify the combined release. Core schema version remains 3.0.6.1.

# CodeCart 3.0.6.1 — Build 2.7.7

- Add fast, server-side search across installed extension history, stable sorting and pagination, and a compact responsive layout. Keep native form navigation available if asynchronous requests fail.
- Archive superseded installation records without deleting their shared files or modification ownership; protect active extensions and preserve uninstall rollback safeguards.
- Localize store identity, homepage SEO metadata and logo using native language tabs, with backward-compatible default-language settings.
- Correct localized homepage canonical and hreflang targets; exclude empty or non-indexable manufacturer pages from the native sitemap.
- Keep optional GA4 events from interrupting product, cart or checkout flows when analytics files are unavailable after a partial upgrade.
- Correct language-tab accessibility and keyboard navigation in store settings; verify localized store identity and logo via the actual catalog startup path.
- Add targeted regression coverage and synchronize source integrity. Core schema version remains 3.0.6.1.

# CodeCart 3.0.6.1 — Build 2.7.6

- Restore requested red and green status badges with white stock digits in admin.
- Resolve extension-list status from the verified setting used by each legacy extension, without changing its stored configuration or checkout adapters.
- Extend category list controls for enabled status, main menu placement and columns, including nested categories; preserve ordering and indexing controls. Localize concurrent-edit warnings.
- Bundle optional third-party theme compatibility adapter 1.1.8: space the checkout breadcrumb icon, scope menu layout fixes and correct category-wall checkbox geometry without replacing original theme files.
- Rebuild admin CSS and keep source integrity synchronized. Core schema version remains 3.0.6.1.

# CodeCart 3.0.6.1 — Build 2.7.5

- Align Merchant Center feed and product structured data: validate GTIN, handle offer price and stock consistently, and publish verified product variant groups. Add bounded caching and feed/page consistency diagnostics.
- Add opt-in native GA4 ecommerce events with explicit consent, per-store configuration and transaction deduplication; retain the existing analytics mode.
- Add native SEO diagnostics for imported Search Console reports, URL inspection results and bounded internal-link audits. No automatic external account connection.
- Add opt-in sampled Web Vitals and crawl diagnostics with bounded local aggregates; avoid retaining raw visitor URLs or identifiers.
- Add an optional Merchant API v1 CLI publisher with dry-run, dedicated data source checks, durable queue and retry handling. Automatic external deletion is not performed.
- Compact mobile pagination, keep joined input buttons aligned, and bundle optional third-party theme compatibility adapter 1.1.7 for configured mobile article card counts. Preserve existing desktop navigation and original theme files.
- Update Twig to 3.32.1 and synchronize the dependency inventory and integrity manifest. Core schema version remains 3.0.6.1.

# CodeCart 3.0.6.1 — Build 2.7.4

- Equalize dashboard metric cards and normalize extension icons in the admin header; preserve counters and dropdown content.
- Keep the authenticated session when navigating to HTTP compression diagnostics and localize frame-protection settings without changing protocol values.
- Exclude only the site-specific root `.htaccess` from immutable Core integrity comparisons; continue checking nested protection files and PHP.
- Bundle optional third-party theme compatibility adapter 1.1.6 with guarded recommended-cart prices and preserved multilingual search/news sitemap corrections. The original theme remains unchanged; install the bonus separately.

# CodeCart 3.0.6.1 — Build 2.7.3

- Exclude only the intentional BlackBox ASCII hash keys from the dashboard Unicode column count. Keep real charset mismatches visible. No database changes.
- Restore blue dashboard statistic tiles, white stock counts without outline, and unify native table action icons including Cron and Queue. Use compact 30px desktop actions, allow wrapping on small screens, and invalidate cached admin CSS.
- Restore readable filled status badges only where badges already existed; keep diagnostic values on their normal backgrounds, and translate Referrer-Policy options without changing saved protocol values.
- Normalize configured theme header/footer navigation to the existing store base, preserving external links and store subdirectories. Keep publicly cached image derivatives when clearing runtime/template caches; explicitly warn before image cache removal.
- Link Domovyk health cards directly to the relevant diagnostics or setting; HTTP compression opens the storefront speed check and shows an explicit uncompressed result.
- Show locally bundled country flags and country-name tooltips in the world map, clarify all-time completed payment-country sales, and make active map countries more visible.
- Make order editor step navigation usable without bypassing validation, separate product and voucher tabs, and display 40px product thumbnails in the products and totals tables.

# CodeCart 3.0.6.1 — Build 2.7.2

- Update the locked Twig runtime from 3.31.1 to 3.32.0. Keep support for PHP 8.2–8.6 and leave the core schema version unchanged.
- Update scssphp Source Span to 1.1.1 and the Vite build tool to 8.4.4.

# CodeCart 3.0.6.1 — Build 2.7.1

- Align character counters within single-line and multiline fields, including independently inserted SEO indicators. Preserve normal field height.
- Restore native dashboard card styling when a modified template omits the dashboard class.
- Keep healthy stock counts white on green, with a contrasting text outline.

# CodeCart 3.0.6.1 — Build 2.7.0

- Restore blue edit buttons and use green for preview actions and healthy stock. Align image manager controls.
- Set explicit utf8mb4_unicode_ci defaults for new BlackBox tables. Keep existing tables in engine and charset checks while preserving binary ASCII keys and compatible utf8mb4 fields.

# CodeCart 3.0.6.1 — Build 2.6.9

- Ship one full production archive. Follow the upgrade guide to preserve store configuration, .htaccess, media and storage.
- Route translated product searches and suggestions through the core catalog with optional theme adapter 1.1.4. Keep explicit sorting, repeat searches, literal input and category comparison links working.
- Fix catalog import preview handling, settings submission, modification filters, customer approval list state and an unnecessary API login on order details.
- Adjust dashboard colors, responsive admin controls, image manager spacing and installer layout on narrow screens.

# CodeCart 3.0.6.1 — Build 2.6.8

- Handle malformed UTF-8 in cart and quick cart JSON responses. Preserve explicit admin frame denial in enforced CSP.
- Report unconfirmed SQL restore and notification actions without retrying. Check known legacy Divido files in the admin security tab, including modification copies. No files are removed.
- Optional theme adapter 1.1.3 skips matching product and breadcrumb markup when the core has emitted those nodes. Refresh modifications and theme caches after updating the adapter.

# CodeCart 3.0.6.1 — Build 2.6.7

- Adjust admin dashboard, dark charts, actions, image manager and responsive controls. Add installer and browser visual regression checks.
- Warn about legacy Divido files and PHP patch levels during setup. Stop deleting Divido SDK directories during maintenance.
- Optional theme adapter 1.1.2 uses the patched Core Bootstrap in the supported script list. Refresh modifications and theme caches.

# CodeCart 3.0.6.1 — Build 2.6.6

- Optional third-party theme compatibility adapter 1.1.1: localized accessible quantity and home link names on rendered output; package version follows source XML. Updated compatibility documentation.

- Lost URLs: technical probe filtering, distinction between unresolved leaf and category prefix, exact-path redirects after actual HTML 404, scoped CSV/TXT import, explicit technical cleanup.
- Product variants: opt-in native grouping, candidate preview by explicit model/SKU prefix, independent URLs, store/language filtering and optional theme adapter.
- Marketing Analytics PRO: opt-in local first/last UTM attribution, completed order reports, daily spend CSV import, currency-scoped ROAS and optional recent WebMCP cart-interaction report (AI Ready PRO 1.8.4), explicit consent.
- Customer account: section cards and latest five orders in native CodeCart and Default templates.
- Protected upgrade overlay retains merchant root .htaccess, robots.txt, config and data.
- Optional automatic server Cron search indexing. Product Fitment excluded. External advertising APIs and real-store third-party theme validation remain separate. No release certification until CI and integration tests complete.

# CodeCart 3.0.6.1 — Build 2.6.5

- Add shared SEO pagination validation (404 by default, optional last-page 301 or legacy behavior), first-page canonical normalization and invalid child sitemap handling.
- Configure multiple validated regional hreflang values per language without changing language URLs; verify translation and paginated alternate availability, deduplicate codes and restore language context.
- Update optional third-party compatibility adapter to 1.0.8; preserve older modification refresh and avoid unverified third-party pagination alternates.

- Improve product and article relevance using configurable strict/balanced/extended modes, catalog identifiers, attribute values, multilingual synonyms, editorial metadata and article content; preserve manual relationships and confirmed accessory compatibility.
- Coordinate native recommendation modules, suppress duplicate automatic cards, support contextual sales, popular, recent and special collections without changing manual selections.
- Add an optional native article FULLTEXT accelerator during install/upgrade. Existing ready product search index is reused. Supported third-party news sources keep their compatible selection path without third-party schema changes.
- Invalidate selected source/target recommendation cache entries on local edits. New candidates are discovered at daily expiry; structural, manual relationship and visibility-enabling changes retain broader invalidation. Price/stock edits do not invalidate the search term index.
- Add editable ranking weights, real preview scores and reasons; run 500,000 product / 4,000 publication MariaDB regressions as mandatory publication gate.
- Include all audited 2.6.4 runtime dependency, installer and compressor updates.

# CodeCart 3.0.6.1 — Build 2.6.4 (candidate)

- Refresh compatible Symfony Filesystem 7.4.27, Mbstring Polyfill 1.44.1, League URI and URI Interfaces 7.10.1, Vite 8.4.2 and Playwright 1.66.0; synchronize installer build display and enforce actual compressor versions.
Security fix for Build 2.6.4: Guzzle 8.8.1 / PSR-7 3.6.2 (GHSA-jxpx-53gf-mvvw).

- Unified native and compatible third-party article recommendations, reciprocal editorial relations, daily cache independent of price edits, contextual links, scoped bestsellers, confirmed accessories and diagnostic link audit.
- Storefront analogues are generated on demand with daily caching and store/language visibility checks; no prior full catalog generation is required. Existing manual relations are retained.
- Bundle optional compatibility adapter 1.0.7 from source. Full release and live proprietary theme compatibility remain subject to validation.

# CodeCart 3.0.6.1 — Build 2.6.3 (candidate)

- Validate optional Compatibility PRO 1.0.6 against its stable modification identity, original guards and native header anchors. Publish an explicit protected 2.6.2 upgrade ZIP and checksum; preserve merchant root .htaccess and document recovery of custom XML feed rules.

- Display recoverable trash entries in compact single-line rows with aligned thumbnails, filenames, sizes, dates and restore actions. Preserve full paths in accessible titles; hide secondary metadata on narrow displays without introducing nested scrollbars.

- Resume read-only image-reference scans from source offset zero when the source plan changes, with three bounded restarts and final plan validation. Unstable scans remain unverified; destructive audits retain strict validation. Synchronize scan protocol and template revision markers.

- Compact image manager settings into two responsive groups without horizontal scrolling. Use normal non-sticky line numbers in wrapped native Summernote source view and normalize visible icon-only toolbar controls.

- Reduce repeated image-reference scan work using larger bounded read-only batches and request-local audit plans, with fresh plan validation before trash operations. Add lazy, authenticated raster thumbnails for scan results and trash, and clarify the copy-and-relink action.

- Remove perceptual image matching and its endpoint; retain exact byte-content duplicate scanning and guarded bulk trash. Await the selected CodeMirror theme before first source activation and rebuild gutter geometry after the layout settles, including same-theme opens.

- Add selectable scan results, bulk recoverable trash operations across folders, per-file outcome reports and paginated restoration. Server-owned repeat reference checks reuse the continuation audit and block ambiguous, incomplete, referenced or changed files. Exact duplicate result selection retains at least one group member in the interface.

- Reject stale image manager scan protocols instead of returning misleading folder-only results. Resume read-only reference audits across database columns and source-file chunks; distinguish complete path matches from ambiguous filename hints.

- Run recursive unused-image reports and exact-content duplicate searches across all catalog folders in bounded batches, with progress, cancellation, linked results and explicit incomplete-audit diagnostics. No automatic deletion; existing destructive checks remain in force.

- Expand the native image manager to a responsive near-full-window workspace. Group frequent controls, move secondary actions to labeled menus, and bound context menus to the visible modal.
- Show properties, reference results, photo editing and manager settings in separate overlay panels rather than shrinking the grid. Preserve existing permission checks and file operations.
- Defer native Summernote color palettes until the first dropdown opening; retain legacy third-party initialization behavior. Add browser regression coverage for repeated palette openings and modal layout.
- Keep the CKEditor toolbar on a single row with the image manager among formatting controls; place overflow controls in the native dropdown.
- Add native special-character and escaped code-block insertion in Summernote, and wait for CodeMirror styles before measuring source-view gutters.
- Scale folder icons with thumbnail size, simplify the grid, provide sortable list headers, anchor secondary actions and show images in a modal preview.
- Allow a flat recursive image listing without a search term. Improve reference reporting, prioritize known database columns, expose incomplete scans explicitly and retain fail-closed deletion and restoration safeguards.

# CodeCart 3.0.6.1 — Build 2.6.2 (2026-12-12)

- Extend the native image manager with lazy folder navigation, configurable thumbnail resolutions, compact list view, properties and context actions, drag-and-drop upload, recursive search and exact duplicate detection.
- Normalize new image and folder names; preserve support for legacy punctuation and prevent filename collisions. Copy and relink known image fields without removing original files.
- Protect references in core image columns, descriptions, information pages, blog, third-party theme settings, reviews, installed storefront templates and effective OCMOD files. Block deletion when references are detected or the bounded audit cannot finish. Dynamic and external references remain outside guaranteed coverage.
- Add recoverable single-image trash, exclusive restoration, non-destructive JPEG/static PNG crop, rotation, resizing and watermark copies, a bounded unused-image candidate report and selected image cache cleanup.
- Upload large images in validated 512 KiB chunks within the configured maximum and 64 MiB staging limit. Interrupted transfers require retry; no automatic deletion of unused originals.
- Offer local optional CKEditor 5 with Summernote as the default. Preserve untouched HTML, support the native image manager and fall back when the optional runtime is unavailable.
- Initialize native rich-text editors only in visible tabs, yield between editor creations, defer CodeMirror until source view, avoid eager Bootstrap Tooltip instances and repeated full-page AJAX UI scans. Preserve the legacy code getter/setter for unopened textareas; third-party bundles remain a compatibility boundary.
- Harden frontend DOM rendering and SQL sorting and literal search boundaries; add frontend OSV inventory and regression checks.
- Upgrade Guzzle to 8.6.4 and PSR-7 to 3.6.1, synchronize the dependency inventory and localized component versions.
- Include protected Core upgrade and full installation archives. Actual performance improvements and third-party extension behavior on live stores require staging validation.

# CodeCart 3.0.6.1 — Build 2.6.1 (2026-12-09)

- Protect active extension files and OCMOD records when retiring superseded installations.
- Preflight database ownership, file hashes and transactional tables; recover filesystem and journal snapshots on recoverable transaction failures.
- Include installation identity and actionable failure detail in installer diagnostics.
- Keep the XML editor permanently dark, with separate line numbers, scrolling, responsive sizing and synchronized submission.
- Add 32 installer regression assertions to the release gate.

# CodeCart 3.0.6.1 — Build 2.6.0 (2026-12-09)

- Native, opt-in BlackBox integration with red shield bulk-check action and phone indicators in order list and details.
- Mask API key in settings; configure cache expiry, complaint threshold and automatic checks through the protected scheduler.
- Deduplicate phone checks and manual non-collection reports, retain report audit state, and distinguish errors from confirmed clean results.
- Add Ukrainian, Russian and English translations and mocked transport regression coverage. Live API validation and UI tests are required before production release.

# CodeCart 3.0.6.1 — Build 2.5.9 (2026-12-05)

- Highlight unopened new orders in green with persistent store-wide read state; existing orders are grandfathered at activation.
- Fix dismissible admin alert positioning in both CSS variants.
- Expand image manager search and separate sorting from file actions.
- Restore native article view counts, sorting and aligned columns.
- Refresh database modernization flag during explicit maintenance; ignore views and log only transitions to required.

# CodeCart 3.0.6.1 — Build 2.5.8 (2026-12-05)

- Correct folder creation labels and reversible image sorting.
- Collapse inactive order filters and simplify customer actions.
- Center product table actions, improve image drag handles and separate localized SEO URL rows.

# CodeCart 3.0.6.1 — Build 2.5.7 (2026-12-05)

- Use shared dark-theme separator colors and restore the active tab accent; adapt the observed extension card surfaces without changing extension logic.
- Standardize header spacing and action alignment in the modification diagnostics and image manager dialogs.
- Increase folder icon size while retaining responsive thumbnail dimensions.
- Fix the Twig CSS comment-token collision, synchronize the optimized core stylesheet and its source checksum, and verify modal geometry without resize-animation measurement races.
- Third-party module rendering outside the reviewed selectors remains a separate compatibility boundary.

# CodeCart 3.0.6.1 — Build 2.5.6 (2026-12-05)

- Compact the modification report toolbar, align search beside tabs and make active diagnostic cards toggle back to the full list.
- Preserve modification filters when sorting and keep explicit reset navigation.
- Rebuild storefront notification content from inert markup using an allowlist of formatting elements and validated links.
- Escape product and option names in cart, wishlist and comparison messages, and render counters as text.
- Validate catalog AJAX fragments before DOM adoption, constrain native event handlers, reject unsafe URL schemes and rebuild page metadata without copying active attributes.
- Synchronize the minified common script and its source checksum; add browser regression tests for safe notifications, rejected markup and retained native actions.
- Full-document rendering and installed third-party extension combinations remain separate security and compatibility boundaries.

# CodeCart 3.0.6.1 — Build 2.5.5 (2026-12-04)

- Scope search statistics and clearing to the selected store; expose settings save in the page header and explanatory help in standard tooltips.
- Add permission-checked single and bulk removal of online report entries without deleting accounts or terminating sessions; preserve genuine customer editing.
- Extend regression coverage for search recording, report actions, help folding and preflight protection of sensitive unique collations.

- Synchronize the core schema registry, migration marker, fresh-install seed, CLI and scheduler with version 3.0.6.1. Promote equivalent completed 3.0.6.0 schema markers without replaying older migrations.
- Preserve intentional sensitive utf8mb4 collations in database modernization and block unsafe bulk conversions of mixed legacy/sensitive tables. Use the same metadata policy in the admin, CLI and upgrade diagnostics.
- Keep the blog sort heading and its arrow on one line; maintain responsive scrolling on narrow screens.
- Require schema-version consistency and reproduce the image-queue duplicate-index failure in disposable MySQL/MariaDB regression tests.
- Warnings originating in other deployed modifications require their original modification XML for verification.

# CodeCart 3.0.6.1 — Build 2.5.4 (2026-12-04)

- Align installer version with the sidebar using a shared responsive grid.
- Restore content-driven product and blog table widths, center localized action headers and remove unused product count spacing.
- Standardize native inline form gaps and responsive filter rows.
- Preserve legacy modification anchors and add browser regression checks for header alignment, adaptive table geometry, extra columns and form spacing.
- Installed third-party libraries and modification combinations require separate verification.

# CodeCart 3.0.6.1 — Build 2.5.3 (2026-12-03)

- Audit the full native admin table inventory and correct seven empty-state column spans, Marketplace header grouping and Developer table body grouping.
- Attribute newly introduced simple-table width mismatches to the responsible OCMOD modification during cache refresh. Report complex conditional layouts separately rather than guessing their structure or disabling modules.
- Render shared completeness badges with percentage-accurate circular arcs, rounded ends, red below 50%, amber 50–69%, blue 70–89%, green 90–100%, compact mobile dimensions and dark-theme support.
- Refresh the shared completeness CSS and JavaScript for the six catalog/blog list types; add browser regression coverage and native structural release checks.
- Exact deployed third-party OCMOD combinations and conditional tables still require real rendered fixtures.

# CodeCart 3.0.6.1 — Build 2.5.2 (2026-12-03)

- Remove stray Twig delimiters in Installer 2.0 UPDATE; restore translated warning and backup messages, and consistent section spacing.
- Restore legacy product-list and blog-list OCMOD anchor markup for photo and views column insertion.
- Render installer in three languages and preflight states; render catalog and blog tables with simulated third-party insertions in the release gate.
- Exact installed third-party extension XML and news layouts remain to be verified in deployed environments.

# CodeCart 3.0.6.1 — Build 2.5.1 (2026-12-03)

- Limit square action buttons to explicitly marked native icon-only actions; preserve text in third-party SEO and image tools.
- Stabilize category switches, product title cells, action widths and blog layout. Skip positional enhancement on mismatched OCMOD rows; refresh shared asset cache keys.
- Copy customer telephone numbers from the order list using clipboard feedback in all supported admin languages.
- Restore checkout-route field values and actual validation errors on normal settings renders; distinguish auto-selection from an explicit native route.
- Keep the expected database schema version visible before scanning; never report successful modernization after a failed metadata query. Potential redundant indexes remain advisory.
- Add browser and clipboard regression coverage. Third-party generated checkout warnings and asymmetric OCMOD column insertions require their exact extension sources for final verification.

# CodeCart 3.0.6.1 — Build 2.5.0 (2026-12-03)

- Avoid duplicate date/time widgets on product pages when the active third-party theme already provides its own picker; keep native fallback when required theme files are missing.
- Copy a single product directly into its new disabled edit form; copy order numbers, navigate to history and customer orders, open dashboard counters with matching filters, and retain personal pinned work views without credentials or personal search data.
- Synchronize package build across storefront, admin, installer, CLI and Cron entry points.

- Monobank Modern 1.1.3: persist payment creation intent before calling the bank, distinguish definitive rejection from unknown outcomes, retain all invoice attempts, verify provider status and positive statement matches, and retain unmatched signed callbacks. Existing invoice identifiers and settings are preserved during authenticated module schema upgrade.
- Refuse a new invoice while an earlier payment cannot be reconciled; add localized reconciliation warnings and update the optional OCMOD package.
- Add actual consecutive identical checkout and mock-bank integration tests for both MySQL and MariaDB; require Commerce Release Gate before publication. Add verified protected upgrade overlay from Build 2.4.9.

# CodeCart 3.0.6.1 — Build 2.4.9 (2026-12-03)

- Persist enabled native order-mail events atomically with order history; render messages in the protected queue worker and commit delivery jobs together. Preserve legacy event fallback for unmigrated stores, reject duplicate render ownership, and serialize ordinary mail enqueue deduplication.

- Distinguish checkout generations by persisted cart row and voucher identities; ignore generated voucher redemption codes in retry fingerprints, reject expired checkout results, and roll back order creation if idempotency ownership is lost.

- Publish a separate complete protected Core upgrade overlay, independent of the baseline ZIP name, with SHA-256 and exact payload validation. Full ZIP remains for new installations; the protected overlay does not replace merchant files or remove unknown files.

- Replace image-picker polling with change/cancel events. Snapshot WebP candidates once per session-owned job, persist the cursor and totals per file, cancel or resume without rescanning; expire abandoned manifests. Check all installer cells for overflow.

- Harden administrator password recovery: invalid links cannot disable recovery, tokens are stored as digests and consumed conditionally, and credential changes invalidate existing admin sessions.
- Guard administrator account and group mutations in models and controllers; preserve the migration-defined root group, reject privilege escalation and serialize role changes.
- Verify complete SQL backup writes and delete failed temporary exports; prevent caching of sensitive downloads.
- Share applied order filters across list, count, links and CSV; limit preview to 20 items with total/link and cancel stale preview requests. Invalidate hidden product-filter IDs on user edits.
- Preserve unsaved form edits on rejected/partial AJAX saves; keep storefront error notifications visible and stop autoplay immediately on reduced-motion changes.

- Filter localized product collections before LIMIT; rank promotions by the actual active priority-winning offer and cover both languages and legacy collection APIs in database QA.
- Wrap installer requirement/status cells on small screens; report database version check failures explicitly and replace unrestricted PHP environment dumps with an allowlisted diagnostic report.
- Remove unused PayPal assignment, Twig loop keys and overwritten schema diagnostic values; share native and legacy product collection business rules.
- Gate publication on the measured 2.4.8 duplicate-line budget and verify installer status visibility at 320/390 px.
- Align the installer seed articles with the supported PHP 8.2–8.6 runtime; do not lower dependency platform constraints.

# CodeCart 3.0.6.1 — Build 2.4.8 (2026-12-01)

- Update archives now carry every shipped application file, including unchanged controllers, models, languages, images, CSS/JS, fonts and the entire Composer vendor tree. Verify every included file against the full release ZIP; exclude live configuration, merchant media and non-vendor storage. Keep historical archive names and direct 2.4.7 update.

- Add microphone and stop to the Font Awesome Core scanner and generated solid WOFF2 subset; retain AUTO fallback for genuinely unsupported icons.
- Restore runtime SHA-256 integrity warnings for changed or missing stock admin/catalog language flags, with regression tests before and after restoring official files.
- Repair a missing first-party product extra-tab table during normal UPDATE and explicit Repair even when stored schema markers are current; preserve existing tab data.
- Increase safe schema repair web batches from 5 to 20 operations with a cooperative time budget; preserve the 64 MiB threshold, backup requirement and DDL lock safeguards.
- Test already-migrated stores with a deliberately missing extra-tab table on PHP 8.2 and 8.6.
- Preserve source ZIP entry metadata during update packaging; retain byte-level verification.
- Fetch mini-cart content once after adding a product; avoid duplicate daily commerce queries in attention notices, skip disabled dashboard sections and use index-friendly date ranges for daily totals.
- Pause queued catalog quality requests in hidden tabs and throttle fallback scroll/resize checks.
- Sort by effective price with special-first short-circuit lookup, preserve zero prices and customer-group/date rules; sort promotions by the actual priority-winning price and skip unused rating queries. Verify real listing methods on both database engines.

# CodeCart 3.0.6.1 — Build 2.4.7 (2026-12-01)

- PHP: extend the core, Composer platform constraint, installer and compatibility checks to PHP 8.6 while retaining PHP 8.2–8.5. Require clean runtime installation, checkout and HTTP tests on PHP 8.4 and 8.6 for both database engines before release.
- QA: check PHP range consistency across all runtime gates, verify displayed component and compressor versions against locked sources, and exercise SQL backup/restore round-trip on both database engines.
- Catalog: aggregate approved review ratings and counts together for the selected product IDs; bound hydration to batches of 500 IDs while preserving order, store, language and customer-group price selection.
- Integration QA: compare full catalog rows with legacy review queries, including fixture EXPLAIN on both database engines.
- Cart: aggregate quantities by product ID once for minimum-quantity checks, including different options of the same product.
- QA: compare a fixture-only ranked price query with indexed scalar lookups for active discount and special selection; retain existing production pricing until measured.
- No new production indexes or database configuration changes; benchmark on a staging copy before further query-plan changes.

# CodeCart 3.0.6.1 — Build 2.4.6 (2026-12-01)

- Schema maintenance: exact table and column collation checks, full summary counts, B-tree prefix coverage, advisory redundant index detection, serialized strict bounded repair, metadata-preserving numeric and text widening, and protected custom columns/foreign keys/large tables. Supervised CLI schema-check and schema-repair, explicit backup confirmation and read-only catalog EXPLAIN diagnostics.
- No automatic destructive index removals or speculative production indexes; query-plan measurement precedes further optimization.

# CodeCart 3.0.6.1 — Build 2.4.5 (2026-11-29)

- PHP diagnostics: actual admin WEB/FPM, storefront WEB/FPM and CLI snapshots; separate display_errors, display_startup_errors, log_errors, OpenCart settings and effective resource limits. No shell execution from web; missing/stale samples are explicitly marked.
- PHP performance: opt-in 15-minute, 10% sampled request profiler; nested controller, model, event, Twig and SQL timings; SQL count, slow count, total time and peak memory; protected bounded report and localized controls. No raw SQL or request arguments in the new profiler.
- Storage maintenance: 10 MiB application error logs with three archives and streaming downloads; coalesce exact repeated PHP warnings within each request. Daily bounded retention for successful/failed Cron (14/90 days), mail (30), activity/search (90), closed notices (62), final failed queue jobs (30), security (90 default), expired authorizations, DB sessions and native file cache. No request-time search/mail/online mass deletes; legacy detailed search is opt-in. Admin maintenance overview, on-demand table size estimates and confirmed manual cleanup. Scheduled backup default remains seven verified copies.
- Third-party galleries and independent modules remain unchanged.

# CodeCart 3.0.6.1 — Build 2.4.4 (2026-11-29)

- Admin: normalize keyboard-accessible help buttons in ordinary labels and control labels.
- Font Awesome 7.3.1: add 11 legacy and current Core icon names with verified solid/regular glyphs, update the icon picker and version font URLs.
- Storefront performance: AUTO and placeholder resolution read the icon scan cache without recursively scanning files on page requests; absent or expired results use safe Full fallback.
- Authorized Cron: refresh expired icon scans under a nonblocking lock; no new task or database migration.
- Release: add icon cache regression to the full gate and changed-files archive from build 2.4.3.

# CodeCart 3.0.6.1 — Build 2.4.3 (2026-11-29)

- Compatibility: recover settings for the active theme after catalog startup when the vendor OCMOD did not initialize them; preserve existing settings and avoid duplicate calls, disabled themes and cron requests.
- OCMOD: classify skipped operations, rollbacks and neutral messages correctly; report zero applied operations without equivalent contracts as not applied.
- Release: provide a changed-file archive from build 2.4.2.

# CodeCart 3.0.6.1 — Build 2.4.2 (2026-11-29)

- Admin: align the error-log action, reuse native help tooltips and restore empty product image previews.
- SEO: normalize language-switch links after rewrite hooks; warn about active legacy language-folder modules when native language prefixes are configured.
- Icons: extend Font Awesome Core with equals and circle-notch, including its legacy FA4 alias.
- Scheduler: omit empty automatic runs of four known built-in handlers, retain errors and manual executions, and prune historical empty runs during daily security maintenance.
- About: show installed Composer versions and build/QA tool versions, clarify removed frontend dependencies.

# CodeCart 3.0.6.1 — Build 2.4.1 (2026-11-29)

- Search statistics: recover a missing search statistics table on package-only updates or a MySQL 1146 error, without dropping existing counters. Other database errors remain visible.
- Compatibility: guard missing optional theme settings in product and module data and normalize supported stock-sort modifications without changing configured values.
- Bonuses: eliminate historical duplicate packages and generate the optional compatibility package from source.

# CodeCart 3.0.6.1 — Build 2.4.0 (2026-11-29)

- Runtime: PHP 8.2–8.5; Symfony Filesystem 7.4.25 LTS, Twig 3.31.1, HTML Purifier 4.19.1; locked production vendor and installer bootstrap validation.
- Storefront: PhotoSwipe 5.4.4 is the only bundled gallery engine, including blog articles. Native sliders replace Swiper compatibility imports.
- Calendar: dependency-free CodeCart DateTimePicker 1.9.1 with three separate locale dictionaries, desktop and mobile operation, canonical form values and date/time limits.
- Packaging: exclude retired Flot, jQVMap, Swiper, Magnific Popup, Moment and Bootstrap DateTimePicker assets from new packages; never delete existing merchant files during overlay upgrades. Preserve Bootstrap 3, jQuery 3/Migrate and CodeMirror 5 in this branch.
- Frontend: Vite-optimized native module assets, Vitest and cross-browser Playwright regression gates; verify source and optimized asset hashes before packaging.
- Release: require the PHP matrix, installation, upgrade and browser checks before publishing an immutable tag.

# CodeCart 3.0.6.1 — Build 2.3.76 (2026-11-24)

- Installer: the final page of a fresh installation opens again. Build 2.3.75 tied it to installer session data, which is not carried over once the installer switches to the secure storage directory, so a completed installation was redirected to the update login. The page is now available for 30 minutes after `config.php` is written and redirects to the update login afterwards.

# CodeCart 3.0.6.1 — Build 2.3.75 (2026-11-23)

- Security: admin Error Log, OCMOD log and unique-error views escape log text; the Customers Online report links only http(s) referers; checkout address country and zone ids are stored as integers and escaped in JavaScript contexts; blog article buttons escape their target URL; the blog category id is reduced to digits and underscores.
- Security: restoring an OCMOD backup requires the modify permission; the web cron key is shown only to users who may modify the scheduler; order CSV export neutralises spreadsheet formulas; login, affiliate login and reward redirects use the shared safe-redirect check.
- Security: customer and admin device-authorization attempts are counted atomically so parallel requests cannot exceed the limit; a scalar `option` value in the cart no longer raises a TypeError; the installer final page is available only to the session that completed the installation.
- Monobank Payment 1.1.2: an existing invoice is reused only when its amount matches and it is still open; webhooks with a different amount or currency are rejected; a retried webhook re-applies the order status after a failed update; unsigned requests are refused before any API call and public-key refreshes are throttled. The bundled package is rebuilt from source and the release gate now compares every packaged file.
- Compatibility: PHP 8.4 implicit nullable parameters and PHP 8.5 deprecated `imagedestroy()` and `curl_close()` calls removed; mail attachments no longer fail on empty files; the PHP error handler escapes displayed messages.
- Fix: blog article search no longer references columns missing from the article table. Cron and CLI entry points report the same build as the web entry points.
- Installer: database credentials containing double quotes or HTML entities are written to `config.php` unchanged (the old `addslashes()` kept a stray backslash); a user without the modify permission can no longer clear other administrators' pending extension uploads.
- Hardening: the image library skips resizing when GD could not decode the file, session files are created with mode 0600, and the external cron task also blocks carrier-grade NAT, IETF-reserved, benchmarking and 6to4 relay ranges.
- Dependencies: Twig 3.31.0, Guzzle 8.6.0, Terser 5.51.4 in the integrity workflow, Rector 2.8.5 and Playwright 1.65.1 for quality tooling.
- Packaging: the stale Build 2.3.25 archive is no longer tracked; release archives are not committed. Two workflows that commit to main now run only for pushes to main.

# CodeCart 3.0.6.0 — Build 2.3.25 (2026-11-16)

- Storefront Appearance lets merchants set separate page title colors for light and dark mode.
- AI Ready provides an optional read-only WebMCP search tool for the main storefront. It defaults to disabled and supports a Chrome Origin Trial token.
- Core settings and the extension list render their initial content in the first response to prevent late layout shifts.

# CodeCart 3.0.6.0 — Build 2.3.24 (2026-11-16)

- Added a scrollable image manager grid and 16, 32, 64 and 128 entries per page. Sort controls show the selected field and direction.
- The rich text editor inserts original raster images from the media library and translates image options into Ukrainian and Russian.
- Storefront page titles use the theme accent in light mode and a lighter blue in dark mode.

# CodeCart 3.0.6.0 — Build 2.3.23 (2026-11-15)

- Image Manager sorts the current folder by date, name, size, or format before pagination. The manager remembers the selected ordering.
- The editor adds a 75% image width and adjustable horizontal and vertical spacing.
- The production ZIP includes only the maintained payment bonus.
- Corrected static analysis findings and the shared runtime metadata used by the analyzers.

# CodeCart 3.0.6.0 — Build 2.3.22 (2026-11-15)

- Abandoned Carts shows empty reminder statistics before its optional mail history table is provisioned.
- Modifications displays the full search hint as a label and wraps the search controls on narrow screens.
- Fixed PHPStan diagnostics in the category and product controllers and documented the Loader's controller argument contract.

# CodeCart 3.0.6.0 — Build 2.3.21 (2026-11-15)

- Restored the full desktop search width and aligned storefront breadcrumb icons and labels.
- Added previews to both full-screen product photo viewers and corrected the starting photo after selecting a gallery thumbnail or option.
- Category images use the full content width on mobile. On desktop, descriptions wrap around the image.

# CodeCart 3.0.6.0 — Build 2.3.20 (2026-11-15)

- Restored the original compact admin badges and white text on colored badges and warning buttons.
- Added an All products link in the sidebar and next to the active product-statistics filter. Both links clear the product filters.

# CodeCart 3.0.6.0 — Build 2.3.19 (2026-11-14)

- Mobile storefront: the catalog drawer opens to 90% of the viewport, breadcrumbs are shorter, view mode buttons fit alongside the page-size selector, and standard cart cards label unit prices and line totals.
- Administration: compact status badges, an inline photo scan control, aligned Lost URLs settings, and distinct tabs in Core / Compatibility.
- The four minification settings switch the corresponding first-party assets. Missing or stale minified files fall back to their original sources.

# CodeCart 3.0.6.0 — Build 2.3.18 (2026-11-14)

- Mobile CodeCart and Default themes place search and cart on one row, with the full-width Catalog button below.
- The admin sidebar opens filtered product lists for enabled, disabled, out-of-stock and zero-stock products, as well as products without a main photo, category or positive base price. In compact mode the indicators are available from the Products icon.
- A manual photo scan checks original main images in batches. Products with either side below 500 px appear in a separate filter. Press the button again after a reload to resume. The previous result remains available until the new scan completes.

Core schema 3.0.6.0, presentation revision 40. Run the standard backed-up UPDATE on existing stores to add the two photo scan tables.

# CodeCart 3.0.6.0 — Build 2.3.17 (2026-11-14)

Core schema 3.0.6.0; presentation schema revision 39 (was 38). Updated stores run UPDATE in `/install/` once: it adds indexes (see UPGRADE). On a catalog with millions of products the index build takes minutes.

Search and product list on large catalogs (measured on 20 000 products, 3 languages, MariaDB 10.11, SQL time):
- Storefront search was one query with a long OR (name LIKE, `LCASE(code) =` for seven code fields, EXISTS on manufacturers and categories) that could use no index and read every product together with its description. It is now separate indexed queries (name, codes, manufacturer, category, tag) combined by UNION; the matched ids are resolved once for the count and for the page. Results are unchanged: 44 queries × 3 languages (layout, transliteration, codes without separators, typos, tags, special characters, empty result) return the same totals, ids and order as before. Examples: "samsung" 1.3 s → 0.15 s, a typo 1.7 s → 0.15 s, a model code 1.2 s → 0.08 s. A search by tag still reads the descriptions (0.5–0.7 s); a tag cannot be indexed by a substring.
- Code comparisons no longer wrap the column in `LCASE()` (the collation is case-insensitive). On a `_bin` collation the case of a code now matters.
- Administration, Catalog → Products: the list sorted by name read every product row for the sort (0.7 s). It selects the ids through the new index first and loads the 20 rows of the page by id: 0.7 s → 0.06 s for sorting by name, 0.25 s → 0.07 s for model, price, quantity and status. The sort by product id is added as a tie-breaker, so equal values no longer come in a random order.
- Indexes added by the migration and the clean install: `product_description (language_id, name)` and single-column indexes on `product` for manufacturer, model, SKU, UPC, EAN, JAN, ISBN and MPN. The migration is repeatable and keeps an index of the same name that it did not create.

Storefront search suggestions: from two typed characters, up to 6 products (image, name, price, special) and 3 categories under the search field, plus a "all results" link and the corrected spelling when the query had a typo. Keyboard (arrows, Enter, Esc), screen reader support (combobox/listbox), dark theme, 56 px rows on a phone; at most 120 requests per minute per address; suggestions do not enter the search statistics.

# CodeCart 3.0.6.0 — Build 2.3.16 (2026-11-14)

Core schema 3.0.6.0; presentation schema revision 38 (unchanged).

Storefront (CodeCart theme):
- Product page on a phone: a fixed bar at the bottom with the price (and the old price when there is a special) and the Buy button appears when the real Buy button has scrolled out of view. The bar presses the real button, so options, quantity, the AJAX request and the messages are unchanged; with a required option left empty it scrolls to that option and focuses it. It is hidden while the catalog, a dialog, the cart drawer or the cookie banner is open, respects the safe area, and sets `--ccp-sticky-buy-h` on `<html>` for widgets that must move up. Checked in a browser at 360, 390 and 412 px, light and dark, on a simple product, a product with required options and a product that is out of stock.
- Free shipping progress in the mini cart, the cart page and the quick checkout: "Add 399.00 ₴ more for free shipping" with a bar, and "Free shipping!" once reached. It appears only when the Free Shipping extension is enabled with a threshold above zero, for the shipping zone it is set for, and is built from the same sub-total the extension compares with. It follows the currency of the visitor and updates with the cart without reloading. Nothing is added to the page otherwise.
- Registration through the checkout: after too many attempts the message said there was a problem with the order or the payment method; it now says to try later.

# CodeCart 3.0.6.0 — Build 2.3.15 (2026-11-14)

Core schema 3.0.6.0; presentation schema revision 38 (unchanged).

Mobile layout, from phone screenshots of the test site (portrait and landscape):
- Storefront, phone: the cart button and the Catalog button now share one row (half the width each) instead of two stacked full-width bars. When the store has no catalog menu, the cart takes the whole row. The header markup gets one wrapper (`.ccp-head`) around `<header>` and the menu; nothing else in the header changed.
- Storefront, tablet and phone in landscape (768–991 px): a text logo (no image) was set at 33 px, wrapped to three lines and ran over the menu bar; it is 22 px there.
- Administration, phone: the header was two rows (menu and "Add" on top, icons below with an empty gap on the left). It is one row of 44 px targets (40 px under 400 px); "Add" shows the plus only under 480 px. The profile and notification menus opened inside the row and pushed the sign-out button aside; they now open as a panel under the header, in the light and the dark theme.
- Not reproduced: an empty cart button in landscape on the test site. The text is present in the page at 915 px with an empty and with a filled cart; the screenshots show the browser's page-translation icon, which rewrites text nodes, so the cause may be outside the theme.

# CodeCart 3.0.6.0 — Build 2.3.14 (2026-11-14)

Core schema 3.0.6.0; presentation schema revision 38 (unchanged).

Layout and accessibility, from a measured audit (390, 768 and 1440 px, light and dark theme) and measured again after the change:
- Cart on a phone: the table was wider than the screen and the price, the total and the remove button were out of view unless the "modern" commerce style was on. The card layout now applies in every style.
- Storefront on a phone: rows stuck out of the viewport by 3 px on the category, search, sign-in and registration pages.
- Touch targets: header controls, quantity buttons, product buttons, form fields, checkboxes and carousel controls are at least 44 px on a phone. Text smaller than 12 px was raised to 12 px.
- Keyboard focus is visible again on the product tabs, the theme switch and the account menu (the outline was suppressed).
- Contrast: text and button colours below 4.5:1 were adjusted in the storefront and in the administration, both themes. In the dark administration theme the Scheduler set-up block and task names were unreadable (1.08:1 and 1.31:1).
- Form fields without a label now have one: storefront search, cart quantity, search category, agreement checkbox; in the administration the product list filters and row checkboxes, the search page and the Scheduler commands. Language flags in the administration have `alt`.
- Checkout no longer shifts while it loads (layout shift 0.09 → below 0.001): the first step is rendered open instead of being opened by script.
- Sign-in page has a first-level heading. Products list in the administration: the "Image" column header no longer overlaps "Name".
- `.btn-default` in the storefront is flat like the rest of the theme; the 404 page uses the theme accent colour and radius.

- Correction to build 2.3.13: the Ukrainian text of the AJAX error message was written into `common.js`, which the Ukrainian locale check of the release gate rejects. It now comes from the language files (`ui_request_failed`, `ui_request_busy`).

Not changed: text links inside paragraphs and product names stay below 44 px; the registration page still shifts slightly (0.02–0.04) when custom fields arrive.

# CodeCart 3.0.6.0 — Build 2.3.13 (2026-11-14)

Core schema 3.0.6.0; presentation schema revision 38 (unchanged).

Storefront, found by walking the purchase scenarios in a browser:
- Checkout opened under a language folder (`/en/`): the page was in that language, but every step loaded by AJAX, the coupon messages and the saved `language_id` of the order used the language without a folder, so the confirmation e-mail was sent in the wrong language. Background requests go to `index.php?route=...` relative to `<base>` and never carry the folder; they now continue in the language of the page that sent them. Opening an address without a folder in the browser still selects the main language. Checked in a browser: step 2 of the checkout under `/en/` has English labels.
- A request answered with an HTTP error (429 after too many attempts, 409 on a repeated confirmation) left the button disabled on "Loading..." and showed the raw status text twice ("Too Many Requests Too Many Requests"). The button is restored, the message sent by the server is shown, and without one a short message in the page language.
- Product page, live price: with a special price above the quantity discount the lower price was shown struck through above the higher current one. The old price is shown only when the current price is lower.
- Ukrainian: the sub-total and the total were both labelled "Разом"; the sub-total is now "Проміжний підсумок".

# CodeCart 3.0.6.0 — Build 2.3.12 (2026-11-14)

Core schema 3.0.6.0; presentation schema revision 38 (unchanged).

- Storefront, page head: a product, category or page name with a quotation mark or an ampersand was encoded twice, so the browser tab, `og:title`, `twitter:title` and the search result snippet showed `30&quot;` instead of `30"`. The same happened in `meta keywords` and `meta description`. Catalog and request values are already HTML-encoded; the bundled templates now escape the decoded text once (`title_text`, `description_text`, `keywords_text`). `title`, `description` and `keywords` keep their OpenCart 3 content for third-party themes.
- Search page: the query was encoded twice in the page title and in the heading (`&quot;x` shown for `"x`). Checked that `<script>` typed into the search box is still shown as text.

# CodeCart 3.0.6.0 — Build 2.3.11 (2026-11-14)

Core schema 3.0.6.0; presentation schema revision 38 (unchanged).

Compatibility with OpenCart 3 modules (OCMOD), measured with a probe modification of 252 search lines taken from stock OpenCart 3.0.3.8 and with test modules written the way older modules are:
- A `<file>` whose path matches nothing (a theme or an extension that is not installed) rolled back the whole modification. OpenCart 3 ignores such a file, and many modules carry operations for several themes. The file is now skipped and reported as a warning.
- A search line that is not found, without `error="skip"`, rolled back the whole modification. OpenCart 3 drops only the remaining operations of that file and keeps the other files. This is restored; `error="abort"`, an invalid operation and invalid generated PHP still roll the modification back.
- New table `system/config/codecart_ocmod_anchors.php`: 32 lines of OpenCart 3 that read differently in CodeCart (asset version suffix, extra class, escaped output, changed signature) are matched to the CodeCart line of the same place. On the probe 239 of 252 search lines now apply (207 before). The 13 left have no equivalent line because the code was rewritten (product list model, cart price calculation, product image block).
- New regression test `tests/ocmod_legacy_anchor_smoke.php` (53 checks) in the release gate: an entry fails when the template or controller line it points at is edited.
- The Modifications log help text describes the behaviour above in English, Ukrainian and Russian.

Administration:
- Design → Layouts → Add: rows could not be sorted by dragging and the page logged `sortable is not a function`; the sorting scripts were loaded on the edit page only.
- Google Analytics and the default theme settings opened without `store_id` logged `Undefined array key "store_id"` and built links without a store; the default store is used.

# CodeCart 3.0.6.0 — Build 2.3.10 (2026-11-14)

Core schema 3.0.6.0; presentation schema revision 38 (unchanged).

Security, found by an audit of build 2.3.9 and checked with real requests on a clean install:
- `install/cli_install.php` could be started over HTTP: under a web SAPI with `register_argc_argv` on, PHP fills `argv` from the query string, so the command-line installer ran without signing in. It now answers 404 unless started from the command line, as `cli.php` already did.
- Installer UPDATE sign-in: failed attempts were counted in the session only, so dropping the cookie reset the limit and the administrator password could be guessed without the lock-out of the administration sign-in. Failures are now also counted per user name and address in the same table as the administration sign-in. Checked: five failures with a fresh session each are recorded, further attempts are refused even with the right password, and sign-in works again once the lock expires.
- Storefront: a `code[]=x` request to the currency switch stored an array in the session and every following page of that visitor ended in error 500 until the cookie was deleted; another site could send that request from the visitor's browser. `?tracking[]=1` failed the same way. Currency, language and tracking values are now accepted only as strings, and a session that already holds a broken value recovers.

# CodeCart 3.0.6.0 — Build 2.3.9 (2026-11-13)

Core schema 3.0.6.0; presentation schema revision 38 (was 37). Updated stores run UPDATE in `/install/` once to create the search statistics table.

Storefront search, with the useful parts of Smart Search PRO (no index, no extra tables for search itself):
- Wrong keyboard layout: `ghbdtn` finds "привет", `ыфьыгтп` finds Samsung. Words spelled in the other alphabet: `telefon` finds "телефон", `самсунг` finds Samsung.
- Model codes ignore separators: `EOS 5D`, `eos-5d` and `EOS5D` find the same product (model, SKU, MPN). Queries that look like model codes are never re-read as another layout.
- Spelling mistakes and unfinished words: when nothing is found, the words are compared with every word of the product, manufacturer and category names of the store (one wrong, missing, extra or swapped letter; two for long words; also when the word is cut short as well) and the results for the corrected words are shown with a "Showing results for: …" notice. Until now only a "did you mean" hint built from 400 names was offered, and it never appeared because the total was compared as a string. Leading and trailing spaces were already ignored. The word list is cached and refreshed on any product save.
- New Catalog → "Search queries" page: what visitors search for, how often, which searches found nothing even after correction, and which were answered by a corrected spelling; 7, 30 and 90 days. The data is kept 90 days, without IP addresses, and e-mail addresses and phone numbers typed into the box are masked. Bots are not counted. The new table is part of the clean install and of the update run.
- Checked on a clean install: `iphon`, `  iphone  `, `ipohne`, `ipone`, `samsnug`, `samsug syncmaster`, `nikn`, `kanon`, `самсунг`, `никон`, `шзрщту`, `ыфьыгтп`, `eos 5d` return products; `zzzzqq` stays empty and is listed under "No results".

# CodeCart 3.0.6.0 — Build 2.3.8 (2026-11-13)

Core schema 3.0.6.0; presentation schema revision 37 (unchanged).

- Storefront, "notify me when in stock" box (CodeCart theme): the box sat inside the one-column cell next to the quantity field, so the e-mail field collapsed to a few pixels and could not be filled in. It now spans the full width of the purchase block. Checked in a browser on a clean install: the field is 414 px wide and the request is saved.
- The request script no longer depends on a clean JSON reply: PHP notices or other output before the JSON (for example from a third-party module on a site with `display_errors` on) used to end in the generic "could not save" message. The script now reads the JSON out of the reply, and shows the server's own message or the HTTP status when the request fails. A database failure while saving is logged and answered with a message instead of an empty 500.

# CodeCart 3.0.6.0 — Build 2.3.7 (2026-11-12)

Core schema 3.0.6.0; presentation schema revision 37 (was 36). Updated stores run UPDATE in `/install/` once: the migration now also creates the Mail Audit table, which until now was created only by saving the mail settings; a clean install now ships it too (the Mail Audit history showed "structure missing, error 1146" on a fresh install).

- Reminder emails for abandoned carts from a secondary storefront failed with SQL error 1064: the `ssl` column of the store table was not quoted.
- Storefront, "notify me when in stock": the request URL reached the script with `&amp;`, so the product id was lost and the visitor saw an error. The URL is now passed unescaped.
- Administration, "Customer approvals" showed a red "check the form" warning on opening, because the language string `error_warning` was rendered as a message. The Analytics and Advertising extension lists logged `Undefined array key "status"` and showed an empty status column; the status of the default store is now shown, and each store row gets its on/off colour.
- Administration, header: the refresh, quick navigation and theme icons are now the same size as the notification bell.
- Core / Compatibility → About: removed the build, schema and revision line.
- Mail campaigns: the template panel has header and button colour settings (saved for all later campaigns, also applied in the preview before saving) and a separate button to upload an HTML template file; the "load" button no longer fails silently. Colours are accepted only as `#rrggbb`; the header text switches between white and dark by contrast.
- Products list: the bulk edit button is now an icon with a tooltip (the undo button too). A second icon opens a dialog to add the selected products to a category or move them (keep only that category), with a category filter and a confirmation for "move". The category is no longer part of the bulk edit dialog. "Undo last bulk change" also restores the removed categories. Checked on a clean install: add, move and undo give the expected `product_to_category` rows.
- Modifications (OCMOD): search by name, author, code or version; it works together with the status filters and sorting.
- Public documents: wider search field.
- Cart dashboard: the log line for a failed summary now carries the database error code.

# CodeCart 3.0.6.0 — Build 2.3.6 (2026-11-12)

Core schema 3.0.6.0; presentation schema revision 36 (unchanged).

- Administration, unsaved-changes guard (added in 2.2.8): ticking rows in a list page (products, orders, customers and so on) counted as an unsaved change, so navigating away after selecting rows asked "Leave site?". The guard now watches edit forms only and skips list forms that carry row checkboxes. Checked in a browser: ticking a product row no longer prompts, editing a field on the product form still does.
- Whole branch reviewed after builds 2.2.8 to 2.3.5: the administration pages touched by the feedback layer (29 routes) load without new JavaScript errors or server errors compared with build 2.2.7, and the release gate, installation from a clean database and the product, order-support, GDPR, cart and mail flows pass.
- The package must be built after `composer install --no-dev` against the current `composer.lock` (the vendor tree is not in git). Guzzle 7.16.1 and symfony/filesystem 6.4.50, which closes the advisory, are now in the archive; `composer audit` reports no advisories.

# CodeCart 3.0.6.0 — Build 2.3.5 (2026-11-12)

Core schema 3.0.6.0; presentation schema revision 36 (unchanged).

- Supported PHP range is unchanged: 8.1 to 8.5. PHP 7.4 was removed from the Catalog Transfer and Newsletter document CI matrices; both now run on 8.1 and newer. The `PHP_VERSION_ID` guards added to the QA scripts in 2.3.4 are removed together with the calls they protected (`setAccessible()` has had no effect since PHP 8.1, `imagedestroy()` since 8.0).
- CI: one version of each GitHub Action across all workflows (`actions/checkout`, `actions/upload-artifact`, `actions/setup-node` at the current major); previously three different `checkout` majors were mixed.
- CI: new workflow "Dependency Audit" — `composer validate`, `composer audit --locked` (also weekly) and a check that `composer.lock` and `THIRD_PARTY_DEPENDENCIES.json` list the same versions. Security advisories in locked packages used to be found only by hand.

# CodeCart 3.0.6.0 — Build 2.3.4 (2026-11-12)

Core schema 3.0.6.0; presentation schema revision 36 (unchanged).

- PHP 8.5 readiness of the QA tooling: `ReflectionMethod::setAccessible()`, `ReflectionProperty::setAccessible()` and `imagedestroy()` are deprecated in PHP 8.5 and have had no effect since PHP 8.1 / 8.0. The release-gate scripts and smoke tests still run on PHP 7.4 in the upgrade matrix, so the calls are now guarded by `PHP_VERSION_ID` instead of being removed. Shipped code in `upload/` did not contain them.
- The complete release gate (75 checks) passes on PHP 8.3, 8.4 and 8.5 with GD built with AVIF support, and PHP 8.5 reports no deprecation notices from the gate.

# CodeCart 3.0.6.0 — Build 2.3.2 (2026-11-12)

Core schema 3.0.6.0; presentation schema revision 36 (unchanged).

- Dependencies (minor and patch updates, exact pins): guzzlehttp/guzzle 7.16.1, guzzlehttp/promises 2.6.0, guzzlehttp/psr7 2.13.2, league/uri and league/uri-interfaces 7.10.0, symfony/deprecation-contracts 3.8.1, symfony/polyfill-mbstring 1.43.3, symfony/filesystem 6.4.50. The filesystem update closes advisory GHSA-6prc-h956-hxjq reported by `composer audit`. Major versions (Guzzle 8, psr7 3, promises 3, symfony/filesystem 7) are intentionally not applied.
- Third-party theme compatibility: the home banners module of the supported third-party theme was lost because its OCMOD anchor does not exist in the batched CodeCart layout model. The layout model now exposes the `catalog.layout.modules` compatibility contract and the theme adapter appends the module to the configured layout position (ordering, layout list and status flag as before). The theme is not changed.
- Modification compatibility report: one operation that the compatibility layer already satisfies (Twig loader chain) was reported as skipped because the expected search string in the legacy contract table had a typo; the compatibility layer now recognises it.
- New regression test `tests/theme_layout_compat_smoke.php` (17 checks) is part of the release gate.

# CodeCart 3.0.6.0 — Build 2.3.1 (2026-11-12)

Core schema 3.0.6.0; presentation schema revision 36 (unchanged).

- Administration: a short, localized message when an AJAX request receives the sign-in page (expired session) instead of the raw page text; parser errors no longer show the JavaScript exception text in the notification title.
- Administration: notifications in the dark theme keep their status colour on the left edge.
- Quality gates: removed a redundant `method_exists()` guard in the administration header controller (`Document::getAssets()` is part of the same package), which made the legacy PHPStan check fail on that file.
- Release checks: the bundled documentation archive is verified by member names and content (`tools/check_documentation_archive.py`) instead of comparing compressed bytes. Compressed output depends on the zlib implementation of the machine that built the archive. Applies to the full production, production release and release workflows.
- Release packaging: the build number check in `tools/package_production.py` accepted only single-digit components; it now accepts any number of digits per component.
- Changelog wording for build 2.2.8 no longer names a third-party theme, as required by the public documentation policy.

# CodeCart 3.0.6.0 — Build 2.2.9 (2026-11-12)

Core schema 3.0.6.0; presentation schema revision 36 (unchanged).

- Administration: quick navigation on Ctrl/Cmd+K (also a compass button in the header). It filters every link of the left menu, including nested groups and extension menus, and shows the menu path of each result. Arrow keys and Enter open a page, Ctrl/Cmd+Enter opens it in a new tab, Esc closes. Strings are localized (English, Ukrainian, Russian).
- Administration: the unsaved-changes guard also works when the page `load` event has already fired before the script initializes.
- Checked in Chrome on a static harness with the real admin CSS and JavaScript (light and dark theme, desktop and 390 px width): palette, toasts, quick-save bar and the native leave-page confirmation. Not checked on a running store.

# CodeCart 3.0.6.0 — Build 2.2.8 (2026-11-12)

Core schema 3.0.6.0; presentation schema revision 36 (unchanged).

- Administration: one feedback layer (`CodeCartAdmin.toast`, `CodeCartAdmin.ajaxError`). AJAX failures in 26 admin templates used to show the raw server response (often a full HTML page) in a browser `alert`; they now show a short toast with the HTTP status and a one-line summary, and the full response goes to the browser console. Success and error messages that used `alert(json.success)` / `alert(json.error)` use the same toasts.
- Administration: on long forms a floating Save button appears when the page header buttons scroll out of view, and leaving a form page with unsaved changes asks for confirmation. Password and file fields are ignored; a successful AJAX save of the same route resets the baseline.
- Administration: the layout fix for a third-party theme's settings pages moved from an inline `<style>` in the header template to its own stylesheet, loaded only on the two routes that need it.
- Administration: the "New" menu toggle is a focusable link with ARIA state, per-item inline styles were removed, keyboard focus is visible on header, menu, tabs and buttons, and animations are disabled for `prefers-reduced-motion`.
- Administration: `stylesheet.css`, `codecart-admin-ui.js` and `codecart-admin-dark.css` are versioned by the package build, so a browser cache can no longer keep an old copy after an update.
- Not part of this build: replacing the `confirm()` dialogs (87), de-duplicating the dark theme overrides, and storefront fragment responses for catalog AJAX navigation.

# CodeCart 3.0.6.0 — Build 2.2.7 (2026-11-11)

Core schema 3.0.6.0; presentation schema revision 36 (new event; updated stores register it on the next update run).

- Product and category saves are one transaction: when any statement fails halfway, nothing is saved. Before, a failure after the old relations were deleted left the product without its categories and SEO URLs. The public methods (`addProduct`, `editProduct`, `addCategory`, `editCategory`) keep their names and signatures for third-party modifications. Verified against a real database with an injected failure: the product is unchanged with the transaction, and was left half-saved without it.
- E-mailed links no longer act on their own: the newsletter unsubscribe link and the GDPR confirmation link open a page with a button, and only the button (POST) unsubscribes or confirms. Mail scanners that open links can no longer unsubscribe a customer or use up a one-time token.
- Administrator change audit: every create, edit, delete, copy, install, enable and similar change made in the administration is written to the security audit log (Core / Compatibility → Security) with the administrator, the model call and the record id. Submitted form values are never stored.
- Product list, bulk edit: change price (set, by percent or by amount), quantity (set or add), manufacturer and add a category for all ticked products at once. The last bulk edit can be undone; a field is restored only while it still holds the value the bulk edit wrote, so later manual changes survive. Bulk edits and undo are recorded in the audit log.
- Product list: warnings stored in the session (for example an invalid bulk value) are now shown.
- Sales report: comparison with the previous period of the same length (orders, revenue, average order value, change in percent).
- Scheduled database backup (`core.backup.database`, off by default): writes a verified SQL dump with a SHA-256 file to the private storage backup folder and keeps the newest copies (task argument `keep`, default 7). A copy is accepted only after a completeness check, and the visitor heartbeat never runs it. The dump code moved to `CodeCart\Core\SqlBackup` and is shared with the manual SQL export.
- Administrator access after an update: the update now adds every route of the shipped admin controllers to the root administrator's group (permissions are only added, never removed). Stores whose Administrator group lacked newer routes showed "insufficient permissions" on Modifications and System notifications and hid the on/off switches in the blog article list.
- Core / Compatibility → About the system: the comparison table OpenCart 3.0.5.x / ocStore 3.0.5.x / CodeCart PRO 3.0.6.x with a status column is back. Versions of the bundled Composer packages in the CodeCart column are read from the installed vendor tree, so they match the package (Twig 3.30.0, Polyfill Mbstring and PHP 8.0 1.43.0), and jQuery Migrate is listed.
- Mail Audit: a missing audit table is no longer written to the error log on every history request; the administrator still sees the repair prompt.
- Audit fixes, each confirmed in the code and, where it runs without PayPal or external services, on a fresh installation:
  - Controller dispatch only calls public methods, so a private or protected method can no longer be reached through a route. The PayPal module migration (`update()`, which drops its tables on an old version) is private and runs from the controller constructor only while PayPal is enabled.
  - The `store_id` URL parameter selects a store only for API routes (administrator order editing). The storefront store always follows the requested domain.
  - Cart: a product with "subtract stock" off is no longer flagged out of stock when its quantity is 0 (it blocked checkout when out-of-stock orders are disallowed).
  - Password reset links (customers and administrators) expire after one hour; a code issued without an expiry is refused. The reset and administrator login forms never echo a typed password back into the page.
  - `Money::normalize()` rounds with `round($value, $scale)`: scaling by hand first turned 79364.02835 into 79364.0283 on PHP 8.4 instead of 79364.0284.
  - ECB currency refresh bridges the missing UAH rate from the NBU whenever UAH is an active currency, not only when it is the base currency; before, a EUR store kept a stale hryvnia rate.
  - A mail campaign in which no message could be sent ends as "failed" instead of "completed".
- Image Manager: deleting a file or folder that products, categories or manufacturers still use now asks for confirmation first and says how many records lose their picture. The delete action also works on Windows hosts again: the path separator was escaped twice, so every delete was refused there.
- Development aid: `define('CODECART_SQL_PROFILE', true);` in `config.php` logs queries slower than `CODECART_SQL_PROFILE_MS` (default 50) and a per-request summary to `sql_profile.log`. Off by default and without cost when off.
- Verified on a fresh installation (MariaDB 10.11, PHP 8.3): bulk edit and undo on real products, the audit rows, the sales report comparison with two test orders, three scheduled backups with rotation, and a restore of the dump into an empty database with identical row counts and a matching checksum of product data.
- Not part of this build: numeric range filters for attributes.

# CodeCart 3.0.6.0 — Build 2.2.6 (2026-11-10)

Core schema 3.0.6.0; presentation schema revision 35 (unchanged).

- Installer: a clean installation selects the utf8mb4 database default; Core detects and safely repairs a database default that is not utf8mb4_unicode_ci.
- Extension lists: the real installation date is kept and shown (the ZIP upload date is gone), with compact enabled/disabled status badges on every extension type.
- Blog: AJAX status and indexing switches in the article list with authorization, independent storefront controls for publication date, ratings and view counters, and the same flags honoured by the blog modules and cards.
- Newsletter: responsive branded renderer with built-in localized designs, logo, signature, unsubscribe link and a readable text version; server-side desktop and mobile preview; the same sanitization for preview and sending.
- Downloads: paid downloads and public documents share one responsive admin layout with search, sortable dates and download counts.
- Mail Audit: missing storage is repaired on demand; browsing the history never changes it.
- PDF icon included in the Core icon package.

# CodeCart 3.0.6.0 — Build 2.2.5 (2026-11-09)

Core schema 3.0.6.0; presentation schema revision 35 (unchanged).

- Transactional e-mail without a server Cron: build 2.1.8 stopped the visitor heartbeat from running the mail queue when the host blocks loopback requests. On such a host password resets, registration and order e-mails stayed in the queue and were never sent. The heartbeat again delivers the mail queue itself; only currency refresh, mail campaigns, cart reminders and stock notices are left to a real Cron.
- Administrator two-factor setup: the recovery codes were shown as one unbroken string (Twig drops a newline that directly follows a tag). They are listed one per line again.
- Release checks cover both fixes (`tests/heartbeat_policy_smoke.php`, `tests/two_factor_template_smoke.php`).
- Verified end to end on a fresh installation: registration, password reset and order e-mails, two-factor sign-in with a code, recovery codes (single use), lock-out after repeated wrong codes, contact form, compare, wishlist, review validation, search.

# CodeCart 3.0.6.0 — Build 2.2.4 (2026-11-09)

Core schema 3.0.6.0; presentation schema revision 35 (unchanged).

- A new installation now enables the Core Product structured data (JSON-LD) switch. Before, the row was missing from the installation SQL: the settings page showed "Enabled" while the storefront printed no Product, Organization or BreadcrumbList data until the settings were saved once. Merchant Center and search engines read this markup from the initial HTML of the product page.
- Updated stores keep the switch as it is (off when it was never set), so no duplicate markup appears next to a theme or SEO extension.
- A Playwright test checks that the product page of a fresh installation carries Product JSON-LD with price, currency and availability in `<head>`.

# CodeCart 3.0.6.0 — Build 2.2.3 (2026-11-08)

Core schema 3.0.6.0; presentation schema revision 35 (unchanged).

- `jquery-2.1.1.min.js` is back as a 1 KB compatibility stub (storefront and administration). Themes and modules made for ocStore/OpenCart 3 that link to this file (for example Listore, NiceTheme, invoice templates) were left without jQuery after build 2.2.2. The stub loads the bundled jQuery 3.7.1 with jQuery Migrate 3.4.1 and does nothing when jQuery is already on the page, so a module that adds the old file after jQuery 3.7.1 no longer replaces it.
- The old 85 KB jQuery 2.1.1 library and the Font Awesome 4 font files stay removed. Font Awesome 4 class names are served by Font Awesome 6.7.2 (784 of 786 icon names; two discontinued brands are not in Font Awesome 6 either).

# CodeCart 3.0.6.0 — Build 2.2.2 (2026-11-08)

Core schema 3.0.6.0; presentation schema revision 35 (unchanged).

- Slideshow, banner and carousel (`codecart-slider.js` 1.2.3): after the slide change the strip slid back to the start with a second animation and showed the next picture for a moment. The reset to the start position is now flushed before transitions are re-enabled, and a size change during a slide change (scrollbar, image load, font swap) no longer resets the strip in the middle of the move.
- `jquery-2.1.1.min.js` is no longer shipped as a library (storefront and administration); build 2.2.3 replaces it with a compatibility stub.

# CodeCart 3.0.6.0 — Build 2.2.1 (2026-11-08)

Core schema 3.0.6.0; presentation schema revision 35 (unchanged).

- Font Awesome 4 font files are not shipped: Font Awesome 4 class names and `font-family: FontAwesome` are served by the bundled Font Awesome 6.7.2 compatibility layer. `jquery-2.1.1.min.js` stays in the package (not loaded by CodeCart) for ocStore-era themes that link to it directly.
- Storefront telephone fields: the input pattern is valid in current browsers (Chrome compiles `pattern` with the `v` flag and previously rejected it, so the format was not checked).
- Verified: legacy ocStore `DB_DRIVER` `mpdo` with storefront, administration and a browser checkout on MariaDB 10.11 and PHP 8.4.

# CodeCart 3.0.6.0 — Build 2.2.0 (2026-11-08)

Compatibility release. Core schema 3.0.6.0; presentation schema revision 35 (unchanged).

- Font Awesome 4 font files (`font-awesome/fonts/`) and `jquery-2.1.1.min.js` are shipped again in the storefront and administration, as in OpenCart 3.0.5.1. They are not loaded by CodeCart; themes and modules made for ocStore/OpenCart 3 that link to these files directly keep working on new installations.
- jQuery Migrate 3.4.1 stays enabled after jQuery 3.7.1 (warnings muted): it restores APIs removed in jQuery 3 that older ocStore-era modules call.
- Release QA: the browser checkout gate installs Playwright from the pinned project dependency and shows its output.

# CodeCart 3.0.6.0 — Build 2.1.9 (2026-11-08)

Core schema 3.0.6.0; presentation schema revision 35 (unchanged).

Added
- Cloudflare Turnstile captcha extension (Extensions → Captcha). Off until configured; verification fails closed when Cloudflare is unreachable.
- jQuery Migrate 3.4.1 after jQuery 3.7.1 in the storefront, administration and installer, so OpenCart 3 modules written for jQuery 1.x/2.x keep working; warnings are muted.
- Content Security Policy mode (CodeCart Core → Security): report-only (default) or enforce. In the administration the enforced policy and frame protection are sent as one header.
- Core / Compatibility → About system: build, schema and live runtime data, component versions compared with ocStore 3.0.3.7 and OpenCart 3.0.4.1 / 3.0.5.1, grouped changes and advantages.

Fixes
- Storefront CMS model called a non-existent customer method (fatal error for logged-in customers).
- Download file names were always replaced by `download.bin` because of a broken pattern.
- PayPal webhook retries on timeouts are limited to three attempts.
- PHP 8.1–8.5: removed deprecated `imagepolygon()` point count, explicit `fputcsv()` escape, no `imagedestroy()` / `curl_close()` / `finfo_close()` calls.
- PayPal capture in the administration kept an undefined transaction status.
- Store health, preflight, mail delivery and relation clean-up failures are logged instead of being silently ignored.

Removed
- An empty migration step and an orphaned template.

# CodeCart 3.0.6.0 — Build 2.1.8 (2026-11-08)

Final audit release. Core schema 3.0.6.0; presentation schema revision 35 (applied by the Installer UPDATE).

Fixes
- Database: mail campaign, mail suppression and stock notification tables are created with `utf8mb4_unicode_ci`. On MySQL 8 they previously got `utf8mb4_0900_ai_ci`, and building a customer mail campaign failed with error 1267 (illegal mix of collations). The update converts existing tables.
- Fresh installations record the current presentation schema. Before, a new store reported "update required" forever, which skipped administrator device authorization.
- Security: failed password logins can no longer fill the two-factor lockout of an administrator; device authorization codes are limited to 5 per account per hour; customer device authorization and GDPR request forms require a CSRF token; the public API rate limit uses the real client IP, cleans up its files and also covers `api/v1/product`; the API hides prices and stock when the store hides them from guests.
- Scheduler: visitor-triggered runs no longer perform network or mail tasks (currency rates, mail, reminders, stock notices) inside a page request and are skipped while a server Cron is active; the lost-URL cleanup task no longer fails without a key; guest cart reminders work for additional stores; consent saving works on HTTP stores and behind TLS proxies; resolved queue notices are cleared and old resolved/archived notices are purged.
- Compatibility with OpenCart/ocStore 3.x extensions: event triggers without wildcards match by prefix again; Twig 2 class names (`Twig_Environment`, `Twig_SimpleFunction`, ...) are aliased to Twig 3; ocStore `DB_DRIVER` `mpdo` is accepted; the installer uses the same SQL mode as the store; PHP 8.4 deprecation in catalog import removed.
- SEO: unprefixed sitemap, feed, payment callback and API URLs are not redirected when every language has a URL prefix; SeoPro returns 404 for unknown path segments, notices changed SEO keywords and keeps encoded query values in canonical redirects; the language and currency switchers keep encoded query values.
- Catalog import: failed or abandoned uploads are removed; file installation errors after a committed import are reported as warnings; NBU settings show their save confirmation; all carrier validation errors are shown.
- Theme: product card content and attribute limit follow the active theme's settings; category and brand wall controls are translated.

Removed
- Duplicate upgrade step 3054, the legacy `php.ini` in the web root (delete it from existing sites), legacy catalog import actions in `tool/backup`, redundant helper guards and development leftovers.

# CodeCart 3.0.6.0 — Build 2.1.7 (2026-11-07)

- System notifications: a deleted notification no longer comes back. Every successful Cron run resolved its task notice, and `resolve()` turned the hidden ("dismissed") row into "resolved", which is listed again; daily tasks therefore restored deleted notices the next day. A hidden notice now becomes "archived" when the problem is fixed and stays in the Archive tab. It reappears only if the problem returns after a fix or its severity rises; a changed failure count no longer reopens it. Deleting or clearing an already resolved notice archives it.
- Keep schema 3.0.6.0; `archived` uses the existing `status` column.

# CodeCart 3.0.6.0 — Build 2.1.6 (2026-11-02)

- Security: administrator two-factor verification is enforced. In earlier builds `startup/totp` tested `isset($this->user)`, which is always false on `Controller`, so the code was never requested and a password alone opened the administration.
- Fail closed: an unreadable two-factor state blocks the administration instead of skipping the check. Only a store that still needs the Installer UPDATE and has no MFA table yet is let through.
- While the second factor is pending, the header, menu, footer, notifications and search behave as signed out.
- After a correct code the session ID and `user_token` are replaced and the originally requested page opens.
- Only failed codes count: 5 per 15 minutes and 20 per 24 hours per account, 15 per 15 minutes per source. The account owner receives an e-mail when verification is locked.
- New "Two-factor verification" page in the profile menu for every administrator: set up, disable, new recovery codes. Each action needs the account password, and the owner is notified by e-mail. View-only accounts (no modify rights, such as a shared demo login) cannot bind the account to a phone.
- Mandatory two-factor per user group (CodeCart Core → Security). Members are sent to set it up at the next sign-in, confirm the setup with a code sent to the account e-mail and cannot disable it.
- The verification form checks the admin token, so a foreign page cannot post wrong codes to lock an account. Missing-table detection also recognises PDO errors (SQLSTATE 42S02).
- Users list shows the 2FA state. An administrator with modify rights on users and CodeCart Core can reset another administrator's second factor after entering their own password; the target is notified.
- Requests with a non-string `route` parameter are normalized instead of failing with HTTP 500.
- Keep schema 3.0.6.0.

# CodeCart 3.0.6.0 — Build 2.1.5 (2026-11-02)

- Cron: SeoPro no longer canonical-redirects `cron.php` and `route=cron/*` requests, so HTTPS Cron URLs and the administration "Run now" button stop failing with HTTP 301. A redirect configured on the hosting side is now reported with its HTTP code and target address.
- Abandoned carts: the consent bridge for guest contacts is injected after SEO URL decoding (`startup/startup/cartRecovery`), so it also loads on `/checkout` and other SEO checkout addresses. Guest contacts store the storefront language; reminders are sent in that language with a language-prefixed one-time recovery link.
- Missing tables are detected by MySQL error 1146 (`CodeCart\Core\DatabaseError`) and created on first use for guest contacts, reminder consent and the Cron run history/heartbeat; fresh installs create the Cron history and heartbeat tables.
- Cron screen: server Cron status with its source, last site-visit run, localized short intervals, success results without the "Technical details" wrapper, "Success" labels and a "Site visit" source in the run history, columns that no longer wrap.
- Abandoned carts screen: sticky action column for the wide table, "No contact left" / "No opt-in" wording.
- Keep schema 3.0.6.0.

# CodeCart 3.0.6.0 — Build 2.1.4 (2026-11-01)

- Generate storefront SEO links from a request-scoped index: taxonomy aliases load once per store/language, product and article aliases are prefetched by listing models, misses are remembered. Applies to native SEO URLs and SeoPro.
- SeoPro cache: the cached keyword map is authoritative while the highest seo_url_id is unchanged, product category paths survive between requests and cache files are rewritten only when changed.
- Batch per-item lookups in compare, header product links, product attributes, category filters, breadcrumbs, blog subcategory counts, blog article lists, account addresses and order options; share layout and module lookups between the four layout positions.
- Lock checkout stock with one ordered statement per table; restock and reprocessing read order options once per order.
- Administration: batch product autocomplete options, customer list login attempts, customer autocomplete addresses, IP totals, form selections, bulk invoice/shipping printing and related/link-table writes; rebuild category paths in memory.
- Cron and import: mail campaigns and stock notifications read suppression, settings and option stock once per batch; catalog import writes main categories per chunk; the SEO alias upgrade backfill preloads existing aliases.
- Keep schema 3.0.6.0 and public model methods.

# CodeCart 3.0.6.0 — Build 2.1.3 (2026-10-23)

- Add explicit contain/cover product image processing, configurable enlargement limits and separate CSS backgrounds for catalog cards, galleries and thumbnails; retain legacy resize contracts.
- Reuse optional native WebP/AVIF conversion after scaling; retain transparency, distinct mode cache keys and AVIF-only Accept cache variation.
- Align mobile article carousel columns with the existing grid breakpoint below 768px, preserving merchant column settings and desktop/list layouts.
- Add validated POST bulk enable/disable for selected OCMOD modifications with confirmation and existing compatibility dirty signals.
- Keep schema 3.0.6.0.

# CodeCart 3.0.6.0 — Build 2.1.2 (2026-10-22)

- Use native administration form submission instead of submitting every form from a legacy IE click handler.
- Ignore outdated autocomplete callbacks after newer requests, input changes, blur or Escape, preserving empty selectors and the public callback API.
- Restore the existing product-view increment in the successful product page controller, leaving list and AJAX consumers unchanged.
- Retain schema 3.0.6.0 and existing extension interfaces.

# CodeCart 3.0.6.0 — Build 2.1.1 (2026-10-21)

- Align the package build reported by storefront, administration, installer, CLI and cron entry points.
- Normalize production ZIP metadata and include a complete entry manifest with file sizes, SHA-256 hashes and source revision.
- Update optional extension packaging to include installer metadata and the maintained compatibility package builder.
- Rebuild bundled documentation from current sources with deterministic ZIP metadata, retaining accepted licenses and notices; verify it in the release workflow.
- Restore the production autoloader and database capability metadata in standalone SEO regression fixtures, preserving existing assertions.
- Serialize administrator TOTP attempts from a shared source across accounts, retaining account limits and replay protection.
- Apply additive presentation revision 33 to undersized IPv6 and order shipping-company columns, including stores already using core schema 3.0.6.0; synchronize fresh-install and CI markers.
- Publish the presentation revision after a successful upgrade journal and core-version save, allowing failed upgrades to retry safely.
- Correct database and legacy-framework analysis contracts, with scoped development-only stubs and regression checks for the affected administration and catalog behavior.
- Validation of the final source and archive is pending.

# CodeCart 3.0.6.0 — Build 2.1.0 (2026-10-16)

- Replace formatting-sensitive extension table and translation-key checks with rendered structure checks and PHP token analysis; add mutation regressions.
- Wire imported notification, language, integrity and SEO checks into the release gate. Missing gates and XML support now fail explicitly; failed checks no longer print contradictory PASS lines.
- Update runtime workflows to compare staged source with the current checkout instead of requiring an obsolete build number.
- Keep schema version separate from package build in integrity generation, write manifests atomically, and retain the GPL license in production archives.
- Review development comments and compatibility behavior. Native theme behavior still requires deployment-specific verification.
- This source revision is not a declaration of production acceptance.

## CodeCart 3.0.6.0 — product list UI patch 3.0.6.4 (2026-10-14)

- Corrected left/right pagination alignment by removing Bootstrap grid classes from the toolbar.
- Added stylesheet URL version parameter for cache busting.
- Product table and core functions unchanged. Underlying core remains 3.0.6.0.

# CodeCart 3.0.6.0 — Product list UI patch 3.0.6.3 (2026-10-14)

- Product listing: one-line truncated product names and models with full-text tooltips.
- Product listing: horizontal view/edit actions and 20/30/50/100 products per page.
- Restored native admin layout by moving the product-list stylesheet inside #content.
- Column widths support third-party OCMOD photo-count columns.
- Aligned pagination to the left and result count/page size to the right.
- Refreshed the product-controller SHA-256 in the integrity manifest to reflect the bundled file.
- This is a full distribution containing the product-list patch; the underlying platform core remains 3.0.6.0.

# CodeCart 3.0.6 (2026-10-10)

- Product list: removed two bulk extra-tab controls from the toolbar. Existing per-product extra tabs, saved content, endpoints, and storefront behavior remain unchanged.
- Category carousel: use matching, single-chevron previous/next icons from the bundled Font Awesome 4 set. Category corner-link icon also uses the bundled icon family.
- Expanded English and Ukrainian project descriptions and browser-based Codespaces publishing instructions. Public project name displays CodeCart 3.0.6 without internal build labels.
- Refreshed the core file-integrity manifest to the actual packaged content, including changes already present in the prior update.

# CodeCart PRO 3.0.6.0 — Production Build 2.0.9 (2026-10-10)

- Fixed homepage hreflang: native language folder roots always end with /, regardless of SeoPro's trailing slash setting for content pages.
- SEO routing delegates language detection to configured language-prefix providers, preventing locale changes from unrelated SEO keywords.
- SeoPro no longer canonicalizes unresolved paths or missing entity SEO URLs to the homepage.
- Product edit: removed the separate Documents tab; free public documents now appear directly beneath paid Downloads in Links, with matching add/remove controls and safe autocomplete rendering.
- Harmonized the public document creation form and manager actions with Downloads. No changes to stored documents, paid downloads or access restrictions.

# Changelog

# CodeCart PRO 3.0.6.0 — Production Build 2.0.8 (2026-10-09)

## Public documents: simplified product-first workflow

- Public document editor now contains only document titles and the file upload. Titles are shown for all currently **active** languages in the OpenCart/ocStore language settings, with matching language flags, like paid digital download names. Original PDF/DOC/DOCX/XLS/XLSX/image/TXT/ZIP rules (25 MiB max) remain unchanged.
- Document type, placement, numeric product/category ID, sorting and publication controls are removed from the public document **form**. Newly saved documents are published automatically; editing an existing document retains its file, descriptions, counters, prior category affiliation and sorting.
- Product form has a new **Documents** admin tab with an autocomplete search of previously uploaded public documents. Multiple documents can be associated with one product; the same document can be associated with multiple products. Removing an association never deletes the physical document.
- The old single-product association format from Build 2.0.7 is migrated safely into the new mapping table on first authorized admin use. Previously linked category documents remain linked, and all public download statistics remain unchanged. The operation is idempotent; it does not rewrite product content or touch paid product downloads.
- Public documents list displays filename, totals, 30-day downloads and download date, without redundant type/placement/status columns. Product and category storefront output remains compatible with bundled views; custom overrides require separate verification.
- Adds `codecart_document_to_product` (InnoDB, DB_PREFIX) to the clean-install SQL, the core schema helper, and installer upgrade script 3054. Existing-store overlay upgrades never require running the installer; migration activates after the first authorized admin visit.
- Paid digital files, order-status entitlements, checkout, paid download counts and storage directories are unchanged. The store is not opened to unauthenticated paid downloads.

## Deployment and limitations

Before installation or upgrade, make a verified backup of site files and database. Install the full Production archive only on a new store. For an existing Build 2.0.7 use the small Existing_Store_Update package to overlay the upload tree (not the installer). Purge Twig/OCMOD caches; open Catalog → Public Documents or an authorized product edit page to activate the new mapping table, then test selecting, saving, editing and removing a document and the storefront tab.

Static tests: PHP 8.4 token parser over all included PHP, PHP lint for changed files, Twig parse for document and product templates, documented SQL/schema inspection, archive and checksum verification. No end-to-end MySQL/MariaDB integration or runtime browser session against a production site has been performed.

# CodeCart PRO 3.0.6.0 — Production Build 2.0.7 (2026-10-09)

## New: public document library

- Separate admin entry **Catalog → Public Documents** next to the built-in paid Downloads section.
- Upload public manuals, certificates, catalogs and technical drawings with names in all active store languages (25 MiB maximum per file; PDF, DOCX/DOC, XLSX/XLS, JPG/PNG/WEBP, TXT and ZIP).
- Public documents are disabled by default, stored in `DIR_STORAGE/public_documents/`, outside the public web root, and always served via an explicit downloadable route with a randomized physical filename and safe attachment headers.
- Link to a product or category via the typeahead lookup (or by numeric ID); CodeCart and default storefront templates show the file automatically when published.
- Separate download statistics for public documents and paid digital files: total, previous 30 calendar days, and last download. Counting starts after this build is installed; old download history is not recoverable from existing aggregate sales records. A count represents a successful streaming attempt, not proof that a remote user kept a full copy.
- Paid digital download authorization is unchanged: only signed-in purchasers whose order is in a configured completed status can retrieve their files. Public document access never reads or bypasses the paid-entitlement tables.
- Fresh-install completed statuses default to **Complete (ID 5)** rather than Complete + Shipped/Delivered. Existing stores retain their configured statuses without changes. This prevents shipping-only status from automatically unlocking paid digital downloads on new stores.
- Adds five independent InnoDB tables using the configured DB_PREFIX, with a fresh-install schema and idempotent upgrade migration (`3053.php`). Overlay upgrades safely initialize the new tables on first authorized visit to Catalog → Public Documents.
- Compatible with the independent OpenCart download records: replacing public documents does not delete previous physical files, and public documents cannot be accessed when their record or feature is disabled.

## Existing release fixes retained

Installer text padding, single chevron category navigation, clean demo banners, consolidated OCMOD diagnostics, status counters and restored OCMOD log tab from 2.0.5/2.0.6 remain unchanged.

## Security and deployment

**Back up the database and website files before installing or upgrading.** Existing-store update packages intentionally omit `install/`, demo data, credentials, config.php, vendor libraries and mutable storefront assets. When uploading public documents, storage must be outside the public web root. The administrator must have access/modify rights to either `catalog/public_document` or the existing `catalog/download` route.

The core adds no encrypted-code runtime dependency. External extensions may require separately configured loaders; do not change core classes to mask incompatible extensions.

**Tests performed:** PHP 8.4 token parser (all supplied PHP), modified PHP `php -l`, Twig parser for affected templates, SQL statement parser, table schema mock and SHA-256 checks. Functional installation, SQL execution against live MySQL/MariaDB, payment provider integration and end-to-end browser checks on user sites were not run and must be validated on staging.

## 3.0.6.0 — Production Build 2.0.6 (2026-10-09)

- Installer: add reliable, responsive horizontal padding to the administration login notice at the end of installation.
- CodeCart Theme: use symmetrical single-chevron previous/next buttons on the Popular Categories carousel.
- OpenCart demonstration slideshow: replace the last two banners (Samsung and Hewlett-Packard) with clean product-only photos on a plain white background. No branded background graphics or promotional overlays.
- Retain all OCMOD fixes from Build 2.0.5 and verified runtime dependencies. No proprietary theme code or encrypted-code runtime loader is bundled.
- Update the build constants and SHA-256 file-integrity manifest to match this production package.

Validation: PHP syntax/static checks, Twig parser, manifest validation and ZIP CRC. Live install and storefront regressions must be verified on a staging deployment before production rollout.

## 3.0.6.0 — Production Build 2.0.5 (2026-10-09)

Maintenance release integrating confirmed OpenCart Modification (OCMOD) fixes:

- Restore visible “Modifications” and “OCMOD log” tabs on existing upgraded stores by clearing Bootstrap layout floats.
- Account for system-level XML OCMOD sources during compatibility checks, including full rollbacks and skipped optional operations, without treating them as DB-installed extensions.
- Keep system-level XML out of the editable extensions table; log and aggregate diagnostics remain accessible.
- Keep modification action buttons compact on one line and allow horizontal table scrolling on narrow screens.
- Distinguish informational diagnostics from blocking modification failures; preserve both light and dark admin styling.
- Update the file integrity manifest to the exact verified contents of Build 2.0.5.
- Include the root GPLv3 LICENSE and align Composer license metadata, while preserving third-party license notices.

Site-specific notes: the legacy `mms.multiselectimage.ocmod.xml` targeting `.tpl` belongs to the installed store and is not part of the CodeCart core release; disable it only after testing the newer multiple-image workflow. External encrypted extensions retain their own hosting requirements, not bundled in CodeCart.

Validation: archive structure, all manifest file digests, PHP 8.4 syntax, Twig parsing, archive checksums. Live installation/checkout/payment regression tests have not been executed for this release.

## 3.0.6.0 — Production Build 2.0.4

This entry identifies the supplied production archive `CodeCart-3.0.6-production-Build-2.0.4.zip`.

- OpenCart/ocStore-based CodeCart core and bundled CodeCart Theme.
- Installation, upgrade, compatibility, nginx and demo documentation.
- Bundled PHP Composer runtime dependencies for the production archive.

A change-by-change comparison against a previous published CodeCart build has not been supplied and has not been verified. Avoid claiming individual fixes, migrations or performance improvements without a tested comparison.

The recommended extension-compatibility target stated in the supplied documentation is PHP 8.1–8.3; the core describes support for PHP 8.4/8.5. Individual third-party components must be tested separately.

## Build 2.1.2

- Demo homepage slideshow: all four default banner images are now neutral CodeCart-style technology banners without brand logos, keeping the existing file names and installer links.

## Build 2.1.3

- Restored the classic default homepage slideshow banner images from the earlier demo set.
- Product page gallery thumbnails now use a horizontal carousel/scroll strip on mobile and desktop instead of wrapping into a tile grid.
- The product gallery shows navigation arrows only when the thumbnails overflow the available width.
- File manager modal footer updated: the multi-select Choose button is aligned cleanly with pagination and behaves better on narrow screens.

## Build 2.1.4

- Extensions > Themes: removed the preview image from the template list so only the theme name is shown there.
- Settings > Store / Main settings: kept the theme preview image and replaced it with the new CodeCart brand banner.
- Replaced CodeCart logo/banner assets across admin, installer, default logo assets, and demo brand images with the new logo.
- Homepage demo slideshow banners restored to the four generated CodeCart demo banners (replacing the legacy set).

## Build 2.1.5

- Replaced all CodeCart logo and theme preview assets with the corrected official CodeCart PRO logo provided by the user.
- Updated admin logo, installer logo, default fallback logo, catalog brand images, and the theme preview image used in store settings.

## Build 2.1.6

- Fixed a fatal Twig parsing error in the admin file manager introduced by inline CSS containing an unintended Twig comment opener.
- Moved the file manager selection-footer styles into the admin stylesheet, preserving responsive layout without Twig conflicts.
- Updated the administrator CSS cache version and integrity records.

## Build 2.1.7

- Theme preview in Stores / Settings now shows a genuine screenshot of the demo storefront, not the CodeCart PRO brand logo. Theme list stays text-only.
- Theme preview URLs include the image modification timestamp to prevent a stale cached picture.
- Retains the Twig file manager unclosed-comment fix from Build 2.1.6 and the official CodeCart PRO logo elsewhere.

## Build 2.1.8

- Normalized active Ukrainian, English and Russian language keys across admin, storefront and installer; preserved legacy optional extension files without creating fictitious controllers.
- Added and aligned 458 English and 443 Russian active language entries, eliminated duplicate definitions, and retained formatting parameter compatibility.
- Localized product gallery navigation, CodeCart editor tools, modal tooltips and AJAX validation messages.
- Back-in-stock email notifications now use dedicated per-language resources for Ukrainian, English and Russian recipients.
- Added a portable i18n CLI audit and multilingual QA documentation.

## Build 2.1.9

- Native language URL routing: interpret recognized legacy `?language=code` selectors only when native language folders are active; physical language prefixes still take precedence.
- SeoPro and standard SEO links: canonicalize old catalog URLs to the corresponding localized paths without the obsolete parameter, preserving supported query arguments and avoiding redirect chains.
- A controlled lookup of default-language aliases supports legacy cross-language product links without mixing target-language SEO cache entries.
- Keep unknown SEO URLs as 404; skip language canonicalization for POST, AJAX, API, payment and feed routes.
- Add automated regression checks for legacy language links, generated product URLs and native startup language selection.

## Build 2.2.0

- System notifications: replace truncated 200-item listing with paginated status-filtered history.
- Dismissing recurring notices now persists until the underlying issue changes; the notice reappears when a resolved condition recurs.
- Clear-read no longer allows unchanged recurring warnings to reappear immediately.
- AJAX actions now show permission, network and server errors rather than silently failing.
- Added an offline notification service regression test and tri-language interface labels.

## Build 2.2.1

- Fixed double HTML escaping of admin notification URLs. Filter pagination and AJAX actions now pass a correct `user_token` without bypassing permission checks.
- Added an Archived filter for dismissed notifications and preserved resolved notification history instead of silently deleting it.
- Removed automatic 30-day notification history purge from the security cron task.
- Added localized session-expired errors for notifications on all three supported languages.

## Build 2.2.2 — Integrity status localization and manifest coverage

- Translate file integrity states in the Store Health dashboard into Ukrainian, Russian, and English without changing machine-readable state codes.
- Verify all previously monitored Core file hashes against the complete packaged release and extend coverage to first-party authentication, SEO language, notification, file manager, dashboard and CodeCart library components.
- Align the manifest version with the official 3.0.6.0 release and add read-only CLI manifest validation and documentation; existing security checks, license rules, and site data remain unchanged.

## Build 2.2.3 — Language resource cleanup

- Localized remaining confirmed user-facing English labels in Ukrainian and Russian admin language resources for shipping/API settings, Google login, currency sources, notifications, storefront health, relation scores and core diagnostics.
- Corrected Russian inherited English strings in retained compatibility language files without renaming language keys or changing technical identifiers.
- Removed a hardcoded English clipboard fallback prompt in the public document list; it now reuses the translated button title.
- Added a read-only, tri-language coverage check for shared dictionaries, value shapes, format specifiers and static language-file references in installer, admin and catalog.
- Kept legacy language packs for optional extensions unchanged except for applicable existing label translations; no executable routes, data or application permissions were changed.

## Build 2.2.4

- Added client-side sorting for all extension categories by name, status, installation status and installation date.
- Extension install date is now recorded on new installations without changing database schema; historical dates are not invented.
- Preserved nested module/store instances and AJAX refresh behavior; added Ukrainian, English and Russian labels.

## Build 2.2.5

- Extensions: added an independent sortable Upload date column alongside Installation date in all 14 extension types.
- Upload timestamp is linked only to a recorded installer package that supplied the extension controller file. Unknown historical dates remain unknown.
- Added language labels in uk-ua, ru-ru and en-gb and extended extension sorting regression tests.

## Build 2.2.6

- Extensions: restored missing status cells in legacy rows so all 14 tables align correctly with their headers.
- Fixed nonfunctional sorting: delegate header clicks at document level because extension lists load through AJAX after the script initializes.
- All five sortable headings now display full localized labels and sort directions, including after an AJAX refresh; grouped module/store rows stay together.
- Fixed 6/7/8-column widths, fixed table layout and mobile-only horizontal table scrolling without widening the admin page.
- Existing unknown historical upload/install dates remain unknown rather than being fabricated. Updated automated extension-table regression checks.

## Build 2.2.7 — Extensions layout and alignment

- Fixed the original admin-sidebar overlap: Styles and scripts previously placed between `#column-left` and `#content` broke the core adjacent-sibling layout selector. These now reside inside `#content`, preserving the standard admin layout.
- Normalized extension table columns: module name left; status, installed, upload/install dates centered; action heading and buttons aligned together in the center.
- Removed the oversized fixed table minimum widths, using compact 6/7/8-column ratios and a horizontally scrollable table container on narrow screens.
- Preserved all sorting handlers, AJAX reloads, nested module rows, dates, permissions and extension settings.
- Added layout regression assertions to the extension sort QA test.
