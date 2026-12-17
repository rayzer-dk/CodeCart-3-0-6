<?php
// Heading
$_['heading_title']     = 'Languages';

// Text
$_['text_success']      = 'Success: You have modified languages!';
$_['text_list']         = 'Language List';
$_['text_add']          = 'Add Language';
$_['text_edit']         = 'Edit Language';

// Column
$_['column_name']       = 'Language Name';
$_['column_code']       = 'Code';
$_['column_sort_order'] = 'Sort Order';
$_['column_action']     = 'Action';

// Entry
$_['entry_name']        = 'Language Name';
$_['entry_code']        = 'Code';
$_['entry_locale']      = 'Locale';
$_['entry_status']      = 'Status';
$_['entry_sort_order']  = 'Sort Order';
$_['entry_url_prefix'] = 'Language URL prefix';

// Help
$_['help_locale']       = 'Example: en_US.UTF-8,en_US,en-gb,en_gb,english';
$_['help_status']       = 'Hide/Show it in language dropdown';
$_['help_url_prefix'] = 'Short SEO URL prefix, for example en, de or pl. The primary language may stay empty. When prefix URLs are already in use, an enabled non-primary language with an empty field receives a safe unique prefix automatically. Enter one folder only, without /, domain or .html.';

// Error
$_['error_permission']  = 'Warning: You do not have permission to modify languages!';
$_['error_exists']      = 'Warning: You added before the language!';
$_['error_name']        = 'Language Name must be between 3 and 32 characters!';
$_['error_code']        = 'Language Code must at least 2 characters!';
$_['error_locale']      = 'Locale required!';
$_['error_default']     = 'Warning: This language cannot be deleted as it is currently assigned as the default store language!';
$_['error_admin']       = 'Warning: This Language cannot be deleted as it is currently assigned as the administration language!';
$_['error_store']       = 'Warning: This language cannot be deleted as it is currently assigned to %s stores!';
$_['error_order']       = 'Warning: This language cannot be deleted as it is currently assigned to %s orders!';
$_['error_url_prefix'] = 'URL prefix must contain only lowercase Latin letters, digits and hyphens (1-32 characters) and must not use a reserved system path!';
$_['error_url_prefix_exists'] = 'This URL prefix is already assigned to another language!';
$_['error_url_prefix_seo'] = 'This URL prefix conflicts with an existing top-level SEO keyword. Choose another prefix or rename the SEO URL first!';

// CodeCart PRO: aligned locale keys
$_['entry_image'] = 'Image';
$_['entry_directory'] = 'Directory';
$_['help_code'] = 'Do not change if this is your default currency.';
$_['help_image'] = 'Example: en-gb.png';
$_['help_directory'] = 'This field is only to enable older themes to be compatible with the new theme system. You can set the theme directory to use on the image size settings defined here.';
$_['error_image'] = 'Image required!';
$_['error_directory'] = 'Warning: Invalid directory!';

$_['entry_hreflang'] = 'Hreflang codes';
$_['help_hreflang'] = 'Optional comma-separated language/region codes for this URL, e.g. en, en-GB. Leave blank for the installed code. x-default is generated automatically.';
$_['error_hreflang'] = 'Enter valid language, script and region codes (up to 16).';
$_['error_hreflang_duplicate'] = 'A hreflang code is already assigned to another enabled language.';
