<?php
// *	@source		See SOURCE.txt for source and other copyright.
// *	@license	GNU General Public License version 3; see LICENSE.txt

// Heading
$_['heading_title']    = 'Developer Settings';

// Text
$_['text_success']     = 'Success: You have modified developer settings!';
$_['text_theme']       = 'theme';
$_['text_sass']        = 'SASS';
$_['text_systemcache'] = 'System';
$_['text_imgcache']       = 'Images';
$_['text_allcache'] = 'System and template';
$_['text_cache']       = 'Success: You have cleared the %s cache!';
$_['text_img_cache']   = 'Success: You have cleared the %s cache!';

// Column
$_['column_component'] = 'Component';
$_['column_action']    = 'Action';

// Entry
$_['entry_theme']      = 'Theme';
$_['entry_sass']       = 'SASS';
$_['entry_cache']      = 'Cache';
$_['entry_systemcache']      = 'System Cache';
$_['entry_imgcache']       = 'Image resizes (this is not a cache, do not delete without a good reason)';
$_['entry_allcache'] = 'Clear system and template caches (keep images)';

// Button
$_['button_on']        = 'On';
$_['button_off']       = 'Off';

// Error
$_['error_permission'] = 'Warning: You do not have permission to modify developer settings!';

$_['text_sass_rebuilt'] = 'Styles rebuilt successfully. SCSS is not compiled during normal admin requests.';
$_['help_sass_runtime'] = 'Prebuilt CSS is used at runtime. SCSS is compiled only by this button or the styles:rebuild CLI command.';
$_['button_rebuild_styles'] = 'Rebuild styles';

$_['text_sass_manual'] = 'Manual build';

$_['help_imgcache'] = 'Existing image URLs can return 404 after clearing. Use only if rebuilding images is necessary. Continue?';
