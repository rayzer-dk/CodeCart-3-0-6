# SEO diagnostics overview

Open **Design > SEO diagnostics** in admin. The page uses existing SEO URL access permission, and only shows direct links to existing tools for which the signed-in user has access. Choose the correct store before importing. No network request or catalog scan runs in the admin page; no generated report or credentials are stored.

## Search Console traffic

In the Google Search Console Performance (Search results) report, choose the store's exact URL-prefix property, Web search type and identical filters. Select two separate complete date periods of the same length (1–365 days, Pacific dates). Export each separately as CSV in English, unzip the archive, and choose either both Chart.csv files or both Pages.csv files. The Chart reports cover complete dates and aggregate the property; Pages reports are page-level exported sums, not the property's totals. Comparisons highlight declines only among URLs present in both tables; missing rows are unknown, not zero. File limit 500 KB per CSV and 1,000 data rows. The metadata of each export is attested by the uploader, not verified by an account connection.

Official docs: https://support.google.com/webmasters/answer/12919797 and https://support.google.com/webmasters/answer/17011364 . No account connection or server-side Google API credentials are required.

## Canonical, hreflang and incoming links

On an authorized site, explicitly run the existing read-only bounded CLI:

```sh
python3 tools/relation_link_audit.py --site https://example.com/ --sitemap https://example.com/sitemap.xml --max-pages 100 --max-sitemap-urls 1000 --delay 1 --output seo-sample
```

Upload seo-sample.json (up to 3 MB). The CLI only examines same-origin homepage and sampled sitemap HTML, takes robots.txt into account, and rejects cross-origin redirects. It now records conflicting HTML canonical declarations, conflicting hreflang targets for a language code, missing self-links, missing reciprocal links on actually inspected HTML targets, and an inspected hreflang target declaring a different canonical. These are HTML evidence and review hints, not Google indexing verdicts; hreflang may also be supplied through HTTP headers or sitemaps. External alternates or unvisited pages have unknown status. Zero incoming links in the sample indicates a possible orphan only: internal links elsewhere, omitted pages, pagination and JavaScript are not proven absent. A non-self canonical/noindex may be intentional. The report includes the homepage even when it is absent from the sitemap. The dashboard lists up to 100 sample issues and direct links to SEO settings; no change is applied automatically.

Google guidance: https://developers.google.com/search/docs/specialty/international/localized-versions and https://developers.google.com/search/docs/crawling-indexing/consolidate-duplicate-urls .

## URL inspection

If you have separately authorized credentials for the Google Search Console read-only URL Inspection API, obtain the indexed URL's JSON response independently. Import the original response and enter the exact inspected URL. The response itself does not echo the requested URL, so this association is explicitly confirmed by the uploader. The dashboard reports actual supplied indexStatusResult fields, with unavailable fields shown unknown. This is the indexed version reported by Google, not a live check. No inspection data is inferred from clicks, sitemap membership or HTML. No credentials enter CodeCart and no query is made to Google.

API reference: https://developers.google.com/webmaster-tools/v1/urlInspection.index/inspect .
