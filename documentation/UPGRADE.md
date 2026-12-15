# Upgrade and repair
[Українська](UPGRADE.uk.md) · [All guides](README.md) · [Community](https://t.me/codecartpro)

**Create and verify a complete website/database backup before updating.** Rehearse on a staging copy with the store's themes, OCMOD, Events, payments and shipping. Runtime upgrade coverage exists for ocStore 3.0.4.1, OpenCart 3.0.5.1 and ocStore 3.0.5.0-Beta; it does not certify every extension combination.

1. Record PHP version, active themes for all stores, storage path and cron tasks. Enable maintenance and stop external imports/queues during file replacement.
2. Preserve store-specific `.htaccess` and `robots.txt` separately; merge the new neutral defaults with reviewed hosting/SEO rules rather than blindly replacing them. Preserve `config.php`, `admin/config.php`, merchant images and actual `DIR_STORAGE`, including downloads, uploads and persistent module data. Overlay application files; do not delete existing theme/extension files or replace the whole site with an empty directory.
3. For an existing store use the complete Core update overlay (the historical filename ends in `changed_files.zip`). It contains every shipped application file and the complete Composer vendor tree, even when unchanged. Upload the contents of `upload/` with overwrite enabled. The overlay excludes live config, root .htaccess/robots.txt/favicon.ico, image/catalog, image/cache and non-vendor storage. It never deletes extra files. Use the full Production ZIP for a new installation; preserve the same merchant paths if using it to update. Keep tools and documentation outside the web root.
4. Open `/install/`, choose **UPDATE**, and sign in as a store administrator authorized to modify users, extensions or Core. Review preflight warnings/blockers, confirm backup and complete the update. Never force a blocked migration.
5. Refresh **Extensions → Modifications**: after the update all OCMOD modifications stay inactive until this refresh. Review compatibility and Problems entries, then clear relevant theme/template caches. Extension Installer's optional automatic refresh is disabled by default.
6. Check login, settings, themes for every store, products, categories, images, SEO URLs, cart, checkout, payments/shipping, cron and logs. Remove `/install/` and restore normal operation after verification.

Never import `install/opencart.sql` into an existing database. Keep the backup until real orders/integrations are checked. Rollback requires matching files **and** database from the same backup.

The updater preserves every store's `config_theme`, store name and configured logo/favicon. CodeCart Theme is added as an option without automatic activation. Persistent storage is preserved. Legacy schema differences can remain as warnings; an upgrade does not guarantee a schema identical to a clean install.

## Compatibility notes

- Twig 3: legacy `Twig_*` PHP class names used by extensions are aliased automatically, but removed template syntax is not. Before updating, check third-party themes and extension templates for `{% for ... if ... %}` (use the `filter` filter or an inner `{% if %}`), `{% spaceless %}` and `{% filter %}` (use `{% apply ... %}`) and the `sameas` test (use `same as`).
- A `php.ini` left in the site root by older OpenCart/ocStore packages is no longer shipped and its directives are obsolete; delete it and set PHP options in the hosting panel.
- `DB_DRIVER` `mpdo` from older ocStore installers keeps working through the bundled PDO driver; `config.php` does not need changes.
- Product indexes: the update builds indexes on the product code columns (model, SKU, UPC, EAN, JAN, ISBN, MPN), on `manufacturer_id` and a full-length `(language_id, name)` index on product descriptions; storefront search and the administration product list read them. Building takes seconds for tens of thousands of products; on catalogs with millions of rows run the update outside peak hours. A prefix index named `language_name` from an earlier tuning is replaced; an unrelated index with that name is kept and the new one is added as `language_name_cc`.
- Build 2.3.18 adds two tables for the manual product photo scan. UPDATE installs them and leaves scanning idle until an authorized administrator clicks Scan photos.

## Repair and modernization

To repair damaged files/dependencies, upload the same production package and choose **UPDATE → Repair current build**. This resynchronizes bundled vendor with active storage, clears template cache and invalidates OCMOD. Completed database migrations are not reset. Refresh Modifications and repeat store checks. Repair cannot restore deleted merchant data.

For remaining MyISAM/older character sets, use **Core / Compatibility → Database Schema → Modernize tables** after a verified backup. Large tables require the CLI path described by that screen. Verify extensions before enabling strict SQL mode; the default connection mode follows OpenCart compatibility.

Support: [support@codecartpro.com](mailto:support@codecartpro.com) · [CodeCart PRO community](https://t.me/codecartpro)

### Store-specific XML feeds

The protected update ZIP deliberately excludes the live root `.htaccess`. Do not replace it with the clean-install file. Keep reviewed extension-specific rules (for example UniShop2 news sitemap, Simple XML feeds and Sitemap PRO) before the generic SEO catch-all. Restore a missing rule from the store's own backup; do not copy another store's domain, language codes or currency settings. For an installed UniShop2 news feed, an unprefixed example is `RewriteRule ^uni_news_sitemap\.xml$ index.php?route=extension/feed/uni_news_sitemap&_codecart_sitemap_clean=1 [L,QSA]`. Confirm the controller is enabled and test both direct and friendly URLs. Language-specific rules must match the store's actual language setup. The clean-install Core does not install third-party feeds. Never disable WAF or storage protection to resolve a feed 404.
