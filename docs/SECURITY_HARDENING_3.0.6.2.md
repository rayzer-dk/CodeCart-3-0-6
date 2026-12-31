# Security hardening plan — CodeCart PRO 3.0.6.2

Status: security work items recorded; implementation and verification are pending.

## Findings from the source-code review

1. Stored XSS protection gaps were identified in manufacturer descriptions and blog category descriptions. The reviewed save paths do not consistently apply the SafeRichHtml sanitizer, while storefront controllers decode HTML entities and templates render the descriptions as HTML.
2. Twig is configured globally with autoescape disabled. Dynamic values therefore depend on each template and data path applying the correct context-specific escaping.
3. The theme editor stores Twig source that is later compiled and rendered. Twig Sandbox is not enabled. Access to theme modification must be restricted to trusted administrators; assess the actual Twig context and available functions/objects before determining the impact.
4. The HTML module intentionally renders administrator-provided HTML. Restrict its modification permissions and treat its content as trusted executable markup.
5. Imported content, third-party modules, direct database writes, and pre-existing database records may bypass sanitization performed by selected admin models.
6. Existing upload and extension-installation checks provide useful controls, but static checks of archive contents are heuristic and do not establish that third-party extensions are safe.

## Required work for 3.0.6.2

- Apply SafeRichHtml sanitization consistently when creating and updating manufacturer descriptions and blog category descriptions.
- Audit all HTML-bearing model write paths, including imports, API integrations, event handlers, and third-party module integration points.
- Audit Twig templates and classify every dynamic output by context: HTML text, HTML attribute, URL, JavaScript, CSS, and intentionally trusted HTML.
- Introduce context-appropriate escaping by default. Keep raw HTML output only for content passed through a reviewed sanitizer or explicitly trusted administrative functionality.
- Evaluate a safe Twig Sandbox policy for user-editable templates. Restrict or disable privileged template editing where safe isolation cannot be guaranteed.
- Restrict HTML module editing, theme editing, OCMOD modification, and extension installation to trusted administrator roles.
- Review existing database content for unsafe HTML and define a safe migration or sanitization procedure.
- Add regression tests for stored XSS in manufacturer and blog category descriptions, imported content, HTML modules, and relevant Twig output contexts.
- Add tests proving that unauthorized users cannot modify the affected records or privileged modules.
- Verify CSP and other browser-side mitigations as defense in depth; do not rely on CSP as a substitute for sanitization and escaping.

## Acceptance criteria

- Stored HTML payloads are neutralized on write or safely encoded on output.
- Plain-text fields cannot introduce executable HTML, attributes, URLs, or script contexts.
- Rich HTML remains functional only through the approved sanitizer and allowlist.
- Privileged Twig and HTML editing is unavailable to non-trusted roles.
- Automated regression tests cover both storefront and administrator rendering.
- Existing records and all supported import paths are included in the security review.

## Scope and limitations

This document records findings and work items only. It does not claim that the vulnerabilities have been fixed. The review was static; dynamic exploit testing and a complete audit of every third-party extension and live-server configuration remain separate tasks.
