# Compatibility
[Українська](COMPATIBILITY.uk.md) · [All guides](README.md) · [Community](https://t.me/codecartpro)

CodeCart preserves OpenCart/ocStore 3.x MVC-L routes, Events and OCMOD integration. Use PHP 8.2–8.3 as the compatibility target for existing extensions. Core also supports PHP 8.4/8.5/8.6 and has CI checks on these versions; individual modules, commercial themes and ionCube packages have their own requirements.

Upgrade runtime coverage exists for ocStore 3.0.4.1, OpenCart 3.0.5.1 and ocStore 3.0.5.0-Beta. Test the exact store on staging before deployment; framework tests and migration coverage do not certify all extensions, live payment APIs or third-party storefront UI. Back up website files and database before changing the system.

Clean installation activates CodeCart Theme only. Upgrade preserves every existing store's active theme, configuration, merchant images and persistent storage. Review Modifications diagnostics after any update.

- [Compatibility Framework for developers](COMPATIBILITY_FRAMEWORK.md)
- [Upgrade and repair](UPGRADE.md)
- [nginx hosting configuration](NGINX.md)

Support: [support@codecartpro.com](mailto:support@codecartpro.com) · [CodeCart PRO community](https://t.me/codecartpro)

## Optional third-party theme adapter 1.1.4 (CodeCart 2.6.9)
The optional bonus is built from its versioned XML source. Install it instead of 1.0.9 (same modification code), refresh modifications and clear Twig and full-page HTML caches. The server-side adapter names quantity controls and icon-only home links in supported rendered theme views, including Twig includes; existing accessible names, scripts, styles and hidden inputs are left intact. Localized labels: Ukrainian, Russian, English, Danish and German. The supplied rendered HTML fixture passed; live installation and PageSpeed score remain to be verified. No changes to the proprietary theme files are required.

## 1.1.1
Optional Product Variants block in the supported third-party product template before content_bottom. Product prices, options and cart behavior are unchanged. Test with actual theme and clear OCMOD/Twig/page caches.

## 1.1.2
Uses the patched Core 2.6.7 Bootstrap for the supported theme script list (3.7.0.0). Refresh modifications and clear merged theme scripts. Verify menu, cart and checkout.

## 1.1.3
On supported product templates, the adapter skips Product and BreadcrumbList independently when Core has already emitted the corresponding node. Refresh modifications and clear template and page caches.

## 1.1.4
On CodeCart builds 2.6.6 and later, product suggestions, matching categories and search results use the core catalog. The optional theme keeps its own presentation. A translated title can match without a separate index while cards keep the storefront language. For attributes, enable and build the core index. If a separate search module is active, enable its cross-language option and rebuild its own index. Refresh modifications and clear theme and page caches after replacing the previous adapter.
