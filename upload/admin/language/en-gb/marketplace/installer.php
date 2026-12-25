<?php
// Heading
$_['heading_title']     = 'Extension Installer';

// Text
$_['text_progress']     = 'Install Progress';
$_['text_upload']       = 'Upload your extensions';
$_['text_history']      = 'Install History';
$_['text_success']      = 'Success: The extension has been installed!';
$_['text_install']      = 'Installing';

// Column
$_['column_filename']   = 'Filename';
$_['column_date_added'] = 'Date Added';
$_['column_action']     = 'Action';

// Entry
$_['entry_upload']      = 'Upload File';
$_['entry_progress']    = 'Progress';

// Help
$_['help_upload']       = 'Requires a modification file with extension \'.ocmod.zip\'.';

// Error
$_['error_permission']  = 'Warning: You do not have permission to modify extensions!';
$_['error_install']     = 'Extension installation taking place please wait a few seconds before trying to install!';
$_['error_upload']      = 'File could not be uploaded!';
$_['error_filetype']    = 'Invalid file type!';
$_['error_file']        = 'File could not be found!';
$_['error_filesize'] = 'The extension archive exceeds the 64 MB limit!';
$_['error_unsafe_archive'] = 'The extension archive failed the security check!';

$_['error_xml'] = 'The modification XML file is invalid!';

$_['button_continue'] = 'Continue';
$_['button_cancel'] = 'Cancel';
$_['text_refresh_modifications'] = 'Refresh modifications';

$_['text_auto_refresh_modifications'] = 'Auto-refresh modifications';
$_['help_auto_refresh_modifications'] = 'After a successful extension install, update or uninstall, rebuild OCMOD automatically. If compatibility issues are found, the extension remains installed and the problem is shown separately.';
$_['text_refreshing_modifications'] = 'Extension change completed. Refreshing modifications...';
$_['text_auto_refresh_saved'] = 'Automatic modification refresh setting saved.';
$_['text_auto_refresh_failed'] = 'The extension change succeeded, but automatic OCMOD refresh did not complete. Open Modifications and review the compatibility result.';
$_['column_status'] = 'Status';
$_['entry_history_search'] = 'Search archive, modification or version';
$_['button_history_search'] = 'Search';
$_['button_history_clear'] = 'Clear search';
$_['help_history_count'] = 'Number of hidden archived records matching the current search. Click Archive on an eligible row first.';
$_['text_history_active_shared'] = 'Active OCMOD, shared files';
$_['help_history_active_shared'] = 'This enabled modification shares files with a newer installation. Check the modifications list and disable only the confirmed obsolete version before archiving.';
$_['text_history_shared_current'] = 'Shared files, latest record';
$_['help_history_shared_current'] = 'This is a later record with shared files and no original rollback backup. It cannot safely be uninstalled.';
$_['text_history_include_archived'] = 'Show archived';
$_['error_history_load'] = 'Could not load installation history. Try again.';
$_['text_history_ocmod_enabled'] = 'OCMOD enabled';
$_['text_history_ocmod_disabled'] = 'OCMOD disabled';
$_['text_history_archived'] = 'Archived';
$_['text_history_recovery'] = 'Recovery required';
$_['text_history_superseded'] = 'Newer installation shares files';
$_['text_history_files'] = 'Recorded files';
$_['text_history_empty'] = 'Empty history record';
$_['help_history_superseded'] = 'Earlier installation with shared files. Archiving retains files and history.';
$_['help_history_legacy_shared'] = 'Original backup is unavailable. Archive this record to retain file ownership and history.';
$_['help_history_archive'] = 'Files, modifications and rollback backups are retained.';
$_['button_history_archive'] = 'Archive history record (keep files and backups)';
$_['button_history_restore'] = 'Restore history visibility';
$_['button_history_remove'] = 'Delete empty record only';
$_['text_history_confirm_archive'] = 'Archive this history record? Files, modifications, settings and backups will not be changed.';
$_['text_history_confirm_remove'] = 'Delete this empty history record only? Installed files, extensions and modifications will not be changed.';
$_['text_history_confirm_uninstall'] = 'Uninstall this package? Files and modifications may be restored or removed if safe. For previous versions use Archive instead.';
