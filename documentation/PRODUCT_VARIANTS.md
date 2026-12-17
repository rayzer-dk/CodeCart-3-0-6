# Product Variants PRO — 2.6.6 development preview
Open the Product Variants button in the product list, enable explicitly, then group 2–50 existing products using 1–5 attribute IDs. Values are read from the existing product attributes; duplicate or incomplete combinations are rejected in the admin language and suppressed in the storefront language. Only visible products in the current store are shown; switching navigates to the independent product URL. OFF performs no storefront database work. Disabling preserves groups; deleting a group does not delete products. No unattended grouping, product schema ProductGroup or advanced axis autocomplete yet. Test before production deployment.

Candidate preview: enter a seed product ID, common model/SKU prefix (3–64 characters) and existing attribute IDs. Candidates must share a category and manufacturer, be ungrouped, include the seed and have 2–50 valid distinct combinations in the admin language. Review and save manually; preview never changes a group or product.

The optional third-party theme adapter 1.1.1 adds independent product links before content_bottom; actual theme rendering remains to be verified on the merchant's store.
