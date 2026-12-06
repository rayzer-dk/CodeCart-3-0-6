# Native storefront quick edit

Enable **System > Settings > Options > Storefront quick edit**. Disabled by default; no database migration. Save settings again after renaming the admin directory (the URL is derived from the admin application's HTTPS_SERVER, not submitted input).

Requirements: HTTPS, same origin, normal CodeCart database admin sessions (OCADMINSESSID). The button is injected into the common footer output after rendering, and uses the existing minimal Font Awesome set with an inline SVG fallback. It is not shown to guests or pending MFA/device verification. Read-only session checks are repeated on click, and the admin application still enforces its normal permissions.

Disable the old Quick_Edit_Unishop2 OCMOD and refresh modifications before enabling the native setting. The native renderer checks the existing footer marker to avoid duplicate buttons; it cannot switch off independent legacy modifiers.

For full-page/CDN caching, bypass cache lookup and storage for requests with OCADMINSESSID and the route common/footer/codecartquickedit. Clear stale page cache after enabling or disabling. Admin HTML has Cache-Control: private, no-store; the endpoint is POST-only, uses a session-bound proof and never embeds user_token in storefront HTML. The actual admin URL receives its normal user_token after click. No extra DB queries or browser requests for visitors without the admin cookie. Separate-domain stores are intentionally unsupported.

Smoke test: php tests/storefront_quick_edit_smoke.php
