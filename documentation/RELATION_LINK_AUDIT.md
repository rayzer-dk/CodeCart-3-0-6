# RelationLayer: audit of possible orphan pages

Run the read-only CLI from the repository root with Python 3.9+:

    python3 tools/relation_link_audit.py --site https://example.com/ --sitemap https://example.com/sitemap.xml --max-pages 500 --output reports/link-audit

Repeat --sitemap for the product, native blog, and UniShop2 sitemap feeds as needed. The default limit is 500 HTML requests, one request at a time, at least 0.5 seconds apart. The audit respects robots.txt, refuses cross-origin redirects, and does not submit forms or use credentials. It writes JSON and CSV reports. Use a staging URL or a low-traffic period for larger audits.

The graph is the homepage plus sampled sitemap pages, not an unrestricted crawler and not Search Console's index. Possible orphan means zero incoming followed links from sampled pages other than the page itself. Unreachable means a page cannot be reached from the homepage in this sampled graph; it may be linked from a page outside the sample. Incomplete runs and blocked/failed URLs are explicitly reported. Neither finding alone is grounds to delete or redirect a page.

The audit is diagnostic only and never modifies a database, layout, or storefront. The tests use fixtures; a live store crawl and load test are separate validation steps.

The MariaDB QA workflow also builds a synthetic 50,000-product / 4,000-post fixture, validates cold/warm recommendations and logs SQL query counts and timing. It is not a full storefront, concurrency, or production performance test.
