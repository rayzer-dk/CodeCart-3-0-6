# Product Variants PRO — 2.6.6 development preview
Open the Product Variants button in the product list, enable explicitly, then group 2–50 existing products using 1–5 attribute IDs. Values are read from the existing product attributes; duplicate or incomplete combinations are rejected in the admin language and suppressed in the storefront language. Only visible products in the current store are shown; switching navigates to the independent product URL. OFF performs no storefront database work. Disabling preserves groups; deleting a group does not delete products. No unattended grouping or advanced axis autocomplete. Test before production deployment.

Candidate preview: enter a seed product ID, common model/SKU prefix (3–64 characters) and existing attribute IDs. Candidates must share a category and manufacturer, be ungrouped, include the seed and have 2–50 valid distinct combinations in the admin language. Review and save manually; preview never changes a group or product.

The optional third-party theme adapter 1.1.1 adds independent product links before content_bottom; actual theme rendering remains to be verified on the merchant's store.

## Google variant data

Explicit groups now share a stable store-specific `productGroupID` and feed `item_group_id`. Each independent page keeps its own canonical URL. The native schema adds a `ProductGroup` with links to visible members; common recognized attributes such as size, color, material and pattern use Google-supported Schema.org properties. Other attributes remain `additionalProperty`. Google may not show rich variants for custom axes. The XML feed uses `item_group_title` and `variant_option` for all real axes, including technical dimensions. No new groups are created automatically; disabling the existing variants switch also disables variant markup and feed grouping.

Check the page and feed with the actual installed theme (especially themes that emit their own Product markup), language, currency and store, and then use the Google Rich Results Test and Merchant Center product diagnostics.
