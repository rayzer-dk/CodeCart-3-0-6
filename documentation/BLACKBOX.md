# BlackBox and unread orders — CodeCart 2.6.0 R6

The optional integration uses the official documented GET `/api?data=` search and POST form fields to `/api_v2` for explicitly confirmed reports. The observed response structure is `data` → buyer object → `tracks[]`; distinct record IDs determine the count. Missing dates are shown as unspecified. The parser also supports recognized summary fields and keeps unknown counts unknown. `count_query` is remaining requests at lookup time. Legacy cached results with unresolved counts can be refreshed manually. Do not treat an external report as verified wrongdoing or automatically block orders. No live requests are made in the test suite. Enable protected server Cron for automatic checks; foreign numbers are skipped.

Settings show a masked saved API key. Revealing it requires an explicit same-origin POST, logged-in session, matching session token and both access and modify permissions. The response is non-cacheable. The default HTML contains only the mask, not the credential. Hiding or leaving the new-key field blank preserves the saved key. The key field and visibility button have separate 8 px spacing and equal height.

Unread-order highlighting retains the existing shared baseline and read markers. FTP-only installs initialize the missing table on demand and degrade safely if CREATE permission is unavailable. Existing orders at initialization are treated as read.

The optional vendor checkout is a separate third-party controller, not bundled core source. The optional checkout fix separates regular and special prices per item; apply only to a compatible vendor version and refresh modifications. The Danish blog language is optional. No store credentials or customer information are included.
