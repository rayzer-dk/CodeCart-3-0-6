# Compatibility-preserving frontend build

Run `npm install --no-audit --no-fund --package-lock=false`, `npm run build:assets`, then `npm run test:unit` with Node 22.12+ (22.18+ recommended). The existing Playwright workflow executes both before the browser tests.

Vite builds only the native storefront module JS/CSS into `build/vite-assets`. The JavaScript is a classic IIFE, not an ES module or a replacement for jQuery. The output uses stable sibling filenames, records the original SHA-256 and reports raw and gzip sizes. No vendor or OpenCart source, template, routes or database schema is modified. The original Terser/Lightning CSS common-asset pipeline stays intact. The staged artifacts are not served in the published release; promotion into production packaging is gated on the browser results, including the same behavior against original and Vite output. The existing StorefrontAssetOptimizer can select verified siblings when storefront minification is enabled, retaining the source fallback.

Unit tests cover actual admin motion behavior and build contracts. Playwright compares original and optimized native storefront controls with the legacy jQuery URL across Chromium, Firefox and WebKit, alongside existing E2E coverage.

The CI-only staging step validates both source and generated SHA-256 values and serves minified siblings from their real storefront URLs. The PHP smoke test uses the production optimizer in a disposable directory: independent CSS/JS flags, preserved query strings and fragments, external URLs, missing siblings and modified sources are checked. A verified asset artifact is uploaded only after all browser projects and PHP error inspection succeed. Staging does not change the published release.
