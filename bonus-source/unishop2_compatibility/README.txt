UniShop2 Compatibility PRO 1.1.3
Optional OCMOD for existing licensed UniShop2 installations. Replaces earlier versions using the same modification code; do not activate two versions at once. No original vendor files or database contents are included. Install only on a compatible UniShop2 store, then refresh OCMOD and theme cache. Quick Edit is a separate optional extension and is not required.
Preserves the fourteen compatibility operations from 1.0.3 and adds news and gallery hreflang, language links, and news sitemap corrections. The current CodeCart core header anchors and representative PHP fixture behavior were checked; live vendor controllers, templates, installed modifications and SEO routing have not been verified. Test product, category, news, gallery and sitemap URLs on a staging store before production activation. Disable the modification and refresh OCMOD to revert.

1.0.7: Optional RelationLayer integration for the known related-news carousel on CodeCart 2.6.4. The adapter replaces the old carousel only if its exact rendered signature is found once. The existing layout module is preferred and no random fallback articles are added. Older cores and unknown theme signatures preserve legacy markup. Internal links are exposed on supported UniShop2 templates only when not already present. The original proprietary Twig/controller sources were not available: verify the OCMOD log and real storefront on staging before enabling the automatic engine.

1.0.8: regional hreflang and verified news/gallery alternatives use the native CodeCart 2.6.5 SEO policy. The obsolete header rewrite is removed; optional news sitemap uses the shared regional aliases. This adapter requires the updated core. Third-party pagination totals still require the installed vendor controller for validation.

1.0.9: accessible names for the shared quantity widget and header/checkout cart fields. Retains the same modification code and all previous operations. No layout or quantity logic changes. Tested against the user's UniShop2 3.7.0.0 source anchors; refresh OCMOD, Twig and page caches and rerun accessibility audit on the installed shop.

1.1.0: apply localized accessible names to rendered UniShop2 quantity controls and icon-only home links, including native Twig includes and AJAX views. Supersedes the 1.0.9 template-only accessibility rules. No JavaScript, database queries or visual changes. Refresh OCMOD, Twig and full-page HTML caches. Verify modification log and rerun PageSpeed on the actual storefront. Tested on provided rendered UniShop2 3.6.7.0 HTML; live installation not verified.

Version 1.1.0 follows 1.0.9. One digit per version component; the OCMOD code is unchanged.

1.1.1: optional Product Variants links in the product view before content_bottom. No cart or product identity changes. Requires the 2.6.6 core, manual family activation and an actual UniShop2 compatibility test after OCMOD refresh.

1.1.2: Uses patched CodeCart Bootstrap on 2.6.7+ for the UniShop2 3.7.0.0 script list. Refresh modifications and clear merged JavaScript and page caches. Verify dropdowns, cart and checkout.

1.1.3: On supported product templates, skip the theme Product and BreadcrumbList separately when Core has already emitted the corresponding node. Refresh modifications and Twig cache. If Core does not provide the flags the theme markup remains unchanged.
