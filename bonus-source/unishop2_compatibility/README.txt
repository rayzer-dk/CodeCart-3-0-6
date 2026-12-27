UniShop2 Compatibility PRO 1.2.1
CodeCart PRO 3.0.6.1, builds 2.6.6 and later. Target theme for search integration: UniShop2 3.7.0.0.

Install this package in Extensions > Installer. Keep only one modification with code unishop2_compatibility_pro_100. If the installer reports a duplicate, remove the previous modification entry after saving its ZIP. Refresh modifications and clear theme, Twig and page caches. Restore the previous ZIP and refresh again to roll back. No theme files, settings or database records need manual editing.

Product results and totals use the CodeCart catalog model for header suggestions and full search. The storefront keeps the current language, category filters, prices and links. The optional product-category list uses all matching products and their linked store categories. Category names and brands have their own theme suggestions. The theme spelling service and character stripping are bypassed. For product matching the core replaces the theme's search-field list and transliteration. The theme description option is honored. For attributes enable and build the core attribute index. Translated product titles are searched without rebuilding an index.

If a separate Smart Search PRO 1.2.1 is installed, enable cross-language matching in its settings and rebuild its own index after adding translations. A ready but empty candidate list in multilingual mode falls back to native name matching. Indexed matches retain priority. Live keystrokes do not count as submitted searches.

Test a known translated product in both directions. Check the header, Enter, Show all, category, explicit sorting, empty results and prices as a guest. Test with other active search extensions on staging. No changes are made to order calculation or payment; version 1.1.6 corrects only recommended product display in the cart.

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

1.1.5: full-search description preference reads actual UniShop2 configuration only on that theme. Correct modern and legacy sitemap integration keeps the native vendor alternate loop on installs without the CodeCart SEO Policy instead of suppressing it. CodeCart-only search, SEO, schema and Relation Layer integrations are not available in ocStore. Vendor ZIP, licensing and files are not included or changed.

1.1.6: Fixes Undefined variable $special in the related products block of UniShop2 3.7.0.0 checkout. Ordinary and promotional prices stay separate, including zero-price promotions; hidden guest prices remain hidden. A single optional OCMOD operation matches the exact faulty code block; already-fixed or changed vendor code is left alone. All previous rules retained. Refresh modifications and clear theme/page caches. No original vendor files are overwritten. If the warning persists, inspect the modification log and exact installed source.

1.1.7: Mobile article modules now honor the native one/two-column choice (two by default). Related articles and news use two cards on phones, and the standard logo carousel honors its native mobile column count. Article metadata wraps in compact mobile cards. Desktop breakpoints, theme sidebar behavior, full-width banners and long reviews stay unchanged. Optional OCMOD rules do not overwrite original template files. Refresh modifications and clear theme/page caches.

1.1.8: Preserve a real nonbreaking space between the checkout home icon and an existing breadcrumb label. Only the first linked breadcrumb in the known UniShop2 checkout template is affected. Other pages and icon-only breadcrumbs retain their original markup.

1.1.9: Main menu category tabs wrap without stretching the parent settings panel; header badge uses explicit line-height and tabular digits, preserving the original color, dimensions, and position. Refresh modifications and clear theme, Twig, and merged asset caches.

1.2.0: Remove the erroneous form-control class from the two UniShop2 Category Wall v2 checkboxes. No other checkbox or theme file is changed.

1.2.1: The UniShop news sitemap explicitly selects the enabled language from lang=uk-ua/ru-ru/en-gb (or another installed locale), regardless of cookie/session, and uses the store default if no lang parameter is present. Invalid locales, disabled sitemap and empty localized maps return 404. Uses localized active records, canonical URLs, language directories and unique article IDs; restores request configuration and session. The exact UniShop2 3.7.0.0 feed source and supplied catalogues were tested locally. Keep only the current modification, refresh modifications and clear caches. No original vendor files are overwritten.
