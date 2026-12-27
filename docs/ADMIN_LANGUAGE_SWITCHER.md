# Administrator language selector

CodeCart PRO has a native, compact flag-only selector in the admin header. Clicking
the flag opens locally installed administration languages without changing which storefront languages are enabled.
The current language is marked with a check. It uses the same header action sizing
as the adjacent theme and notification icons, including the mobile header.

Supported bundled locales: Ukrainian (uk-ua), Russian (ru-ru), English (en-gb).
All three bundled languages appear whenever their admin PHP pack and PNG flag are
installed, even if a language has not been enabled on the storefront. Additional
languages appear only if enabled in the language table with installed admin resources.

Native language tabs and switchers prefer individual local 4:3 SVGs from Flag Icons
7.10.0 for Ukrainian, Russian, English (UK), Danish, Polish, German, and French when their standard flag is
used. The optional languages are not installed or enabled by bundling these SVGs. Only those flags displayed by an active language list are requested; no CSS
flag library or CDN is loaded. PNG filenames and fallbacks remain unchanged for
additional language packs, custom flag paths, and legacy extensions.

A choice is stored per authenticated user in `codecart_admin_language` and persists
across logins and devices. The table is part of the clean-install SQL and is created on existing stores by
core migration `PRESENTATION_SCHEMA_VERSION = 42`. Until migration succeeds the default configured
admin language is used and the authenticated save action reports a failure.

The POST-only route `common/language` requires a valid admin session, matching
user_token and completed MFA. The redirect is constrained to the admin origin and
same session token. Pages retain normal GET filters, search and edit identifiers
when changing language. User preferences do not change config_language_id, config_language, the
global config_admin_language setting in the database or storefront URLs.

Tests: `php tests/admin_language_switch_smoke.php` and `php tests/language_flags_smoke.php` (after installing the Composer lock). Confirm desktop/mobile, light/dark,
each of the three languages, disabled languages, session expiry, multiple admin users,
and no redirect outside the admin base.
