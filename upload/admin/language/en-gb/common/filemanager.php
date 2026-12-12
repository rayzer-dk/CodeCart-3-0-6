<?php
// Heading
$_['heading_title']    = 'Image Manager';

// Text
$_['text_uploaded']    = 'Success: Your file has been uploaded!';
$_['text_uploaded_renamed'] = 'Uploaded %d image(s); %d filename(s) were normalized to safe Latin names.';
$_['text_directory']   = 'Success: Directory created!';
$_['text_delete']      = 'Success: Your file or directory has been deleted!';

// Entry
$_['entry_search']     = 'Search..';
$_['entry_folder']     = 'Folder Name';
$_['text_create_folder'] = 'Create folder';

// Error
$_['error_permission'] = 'Warning: Permission Denied!';
$_['error_filename']   = 'Warning: Filename must be between 3 and 255!';
$_['error_folder']     = 'Warning: Folder name must be between 3 and 128!';
$_['error_exists']     = 'Warning: A file or directory with the same name already exists!';
$_['error_directory']  = 'Warning: Directory does not exist!';
$_['error_filesize']   = 'Warning: Incorrect file size!';
$_['error_dimensions'] = 'Warning: Image dimensions are too large!';
$_['error_filetype']   = 'Warning: Incorrect file type!';
$_['error_upload']     = 'Warning: File could not be uploaded for an unknown reason!';
$_['error_delete']     = 'Warning: You can not delete this directory!';

// CodeCart PRO WebP
$_['text_webp_result'] = 'WebP: converted %d, skipped %d, failed %d.';
$_['button_webp_selected'] = 'Convert selected to WebP';
$_['button_webp_all'] = 'Convert all catalog images to WebP';
$_['text_webp_confirm_all'] = 'Convert all JPG and PNG images in image/catalog to WebP? Originals will be preserved.';
$_['text_webp_progress'] = 'WebP conversion: %d of %d processed...';
$_['error_webp_support'] = 'WebP conversion is unavailable: PHP GD WebP support is not enabled.';
$_['error_webp_select'] = 'Select at least one JPG or PNG image.';

$_['button_select'] = 'Select';
$_['text_sort'] = 'Sort images';
$_['entry_page_size'] = 'Entries per page';
$_['text_sort_reverse'] = 'Reverse order';
$_['sort_date_asc'] = 'Date modified: oldest first';
$_['sort_date_desc'] = 'Date modified: newest first';
$_['sort_name_asc'] = 'Name: A–Z';
$_['sort_name_desc'] = 'Name: Z–A';
$_['sort_size_asc'] = 'File size: smallest first';
$_['sort_size_desc'] = 'File size: largest first';
$_['sort_format_asc'] = 'Format: A–Z';
$_['sort_format_desc'] = 'Format: Z–A';

// CodeCart PRO safe SVG
$_['error_svg_unsafe'] = 'Unsafe SVG content was blocked. SVG files are sanitized and may not contain scripts, embedded content, CSS, event handlers or external URLs.';
$_['text_in_use'] = 'Warning: the selected files are used as pictures by %d product, category or manufacturer records. Delete anyway? Those records will lose their picture.';

$_['button_webp_cancel'] = 'Cancel conversion';
$_['error_webp_batch'] = 'WebP job unavailable or busy. Retry to resume.';

$_['text_search_subfolders'] = 'All images in subfolders';
$_['text_search_truncated'] = 'Search limit reached. Results are partial; choose a narrower folder.';

$_['text_copied'] = 'Copied %d image(s).';
$_['text_relinked'] = 'Created %d image(s), updated %d core references. Originals retained.';
$_['error_copy'] = 'Unable to copy the selected images. Check paths, permissions and size limits.';
$_['error_relink_kept'] = 'Reference update failed or could not be confirmed. Both original and copied images were retained.';

$_['button_copy_images'] = 'Copy selected images';
$_['button_paste_images'] = 'Paste copies here';
$_['button_relink_images'] = 'Relocate references here (keep originals)';
$_['button_rename_image'] = 'Rename and update references (keep original)';
$_['button_toggle_list'] = 'Toggle list / grid';
$_['button_preview_image'] = 'Open full preview';
$_['text_clipboard_images'] = 'Copied %d image paths. Open destination folder and paste.';
$_['text_confirm_relink'] = 'Create new files and update known core references? Original files are retained to protect external links.';
$_['text_rename_stem'] = 'New name without extension:';

$_['button_find_duplicates'] = 'Find exact duplicates (SHA-256)';
$_['text_duplicate_scanning'] = 'Scanning image contents…';
$_['text_duplicate_count'] = 'Identical image groups: %d. No files are deleted.';
$_['text_duplicate_partial'] = 'Scan limit reached; results are partial.';

$_['text_folder_path'] = 'Current folder';
$_['text_select_page_images'] = 'Select images on page';
$_['text_selection_count'] = 'Selected: %d / %d entries';
$_['button_image_usage'] = 'Where used';
$_['text_usage_loading'] = 'Checking references…';
$_['text_usage_total'] = 'Known references: %d';
$_['text_usage_scope'] = 'Checks known database fields, descriptions, settings and literal references in installed storefront templates/code. Dynamic URLs, external sites and arbitrary extension storage cannot be guaranteed. Counts can overlap; identical filenames are conservatively protected.';
$_['error_usage_report'] = 'Unable to check image references.';
$_['text_usage_product'] = 'Products';
$_['text_usage_product_image'] = 'Additional product images';
$_['text_usage_category'] = 'Categories';
$_['text_usage_manufacturer'] = 'Manufacturers';
$_['text_usage_banner'] = 'Banners';
$_['text_usage_option'] = 'Option values';
$_['text_usage_location'] = 'Locations';
$_['text_usage_voucher'] = 'Voucher themes';
$_['text_usage_blog_category'] = 'Blog categories';
$_['text_usage_article'] = 'Articles';
$_['text_usage_article_image'] = 'Article images';

$_['text_thumbnail_size'] = 'Thumbnails';
$_['text_image_format'] = 'Format';
$_['text_image_size'] = 'File size';
$_['text_image_dimensions'] = 'Dimensions';
$_['text_image_modified'] = 'Modified';
$_['text_image_unknown'] = 'Unknown';

$_['text_folder_tree'] = 'Folders';
$_['text_tree_partial'] = 'Folder list is partial. Use the main file list to browse more.';
$_['text_file_actions'] = 'File actions';

$_['button_trash_move'] = 'Move image to trash';
$_['button_trash_open'] = 'Trash / restore';
$_['button_trash_restore'] = 'Restore';
$_['text_trash_confirm'] = 'Move this image to recoverable storage? Known core references are checked, but custom HTML and external links are not.';
$_['text_trash_empty'] = 'Trash is empty.';
$_['text_trash_partial'] = 'Showing a limited number of entries.';
$_['text_trash_moved'] = 'Image moved to trash.';
$_['text_trash_restored'] = 'Image restored.';
$_['text_trash_restore_kept'] = 'Image restored; archived copy retained because cleanup failed.';
$_['error_trash_used'] = 'This image has known references and cannot be moved to trash.';
$_['error_trash_operation'] = 'Trash operation failed. Check the original folder, name conflict, storage permissions and filesystem.';

$_['button_image_properties'] = 'Properties';
$_['text_image_filename'] = 'Filename';
$_['text_image_path'] = 'Path';
$_['text_image_access'] = 'Access';
$_['text_image_write'] = 'Read and write';
$_['text_image_read'] = 'Read only';
$_['text_image_url'] = 'Image URL';

$_['text_usage_details_unavailable'] = 'Reference names are unavailable.';
$_['text_usage_details_limit'] = 'Showing up to 20 distinct accessible records per type.';

$_['button_manager_settings'] = 'Image manager settings';
$_['button_edit_photo'] = 'Edit photo';
$_['text_edit_original_kept'] = 'Processing creates a separate copy; the original is unchanged.';
$_['text_auto_resize'] = 'Automatic resize';
$_['text_max_width'] = 'Max width (px)';
$_['text_max_height'] = 'Max height (px)';
$_['text_jpeg_quality'] = 'JPEG quality (%)';
$_['text_auto_watermark'] = 'Automatic watermark';
$_['text_watermark_path'] = 'PNG watermark path';
$_['text_watermark_position'] = 'Watermark position';
$_['text_watermark_size'] = 'Watermark width (%)';
$_['text_rotate'] = 'Rotate (degrees)';
$_['text_crop_width'] = 'Crop width';
$_['text_crop_height'] = 'Crop height';
$_['text_apply_watermark'] = 'Apply configured watermark';
$_['text_save_copy'] = 'Save copy';
$_['text_edit_crop_help'] = 'Crop coordinates refer to the original before rotation. Zero disables crop. JPEG/PNG only.';
$_['text_manager_saved'] = 'Image manager settings saved.';
$_['error_manager_settings'] = 'Invalid or unavailable image manager settings.';
$_['text_edit_copy_saved'] = 'Edited copy saved.';
$_['error_edit_image'] = 'Unable to edit image. Check format, dimensions, orientation and watermark.';
$_['text_processed_copies'] = 'Processed copies: %d.';
$_['text_processing_skipped'] = 'Images skipped during processing: %d. Originals retained.';

$_['button_find_unused'] = 'Find images without known references';
$_['button_clear_image_cache'] = 'Clear selected image cache';
$_['text_unused_count'] = 'Candidates: %d / %d checked';
$_['text_unused_partial'] = 'Scan limited to part of this folder.';
$_['text_select_unused_visible'] = 'Select visible candidates';
$_['text_cache_confirm'] = 'Remove generated cache variants for selected images? Originals remain unchanged.';
$_['text_cache_removed'] = 'Cache files removed: %d.';
$_['text_cache_partial'] = 'Cache cleanup was partial or some files could not be removed.';
$_['error_cache_cleanup'] = 'Unable to clean image cache.';

$_['error_chunk_upload'] = 'Chunked upload failed. Check file size, server limits and connection, then retry.';
$_['text_chunk_uploaded'] = 'Uploaded images: %d.';
$_['text_chunk_partial'] = 'Already uploaded before the error: %d.';

$_['text_crop_reset'] = 'Reset crop';
$_['text_watermark_selected'] = 'Select a PNG in the file list to use as watermark';

$_['error_content_audit_incomplete'] = 'Content reference audit incomplete. Deletion is blocked and unused candidates are not shown.';
$_['error_content_image_used'] = 'Image is referenced in content, settings or template code. Deletion is blocked; use the reference report.';
$_['text_usage_uni_news'] = 'UniShop news';
$_['text_usage_uni_news_category'] = 'UniShop news categories';
$_['text_usage_uni_gallery'] = 'UniShop galleries';
$_['text_usage_uni_banner'] = 'UniShop category banners';
$_['text_usage_information'] = 'Information pages';
$_['text_usage_help'] = 'What is checked?';
$_['text_usage_report_incomplete'] = 'The search is incomplete; further references may exist.';
$_['text_usage_none'] = 'No references found in the checked sources.';

$_['text_unused_unverified'] = 'Unverified: %d images with no match so far. The audit is incomplete; deletion is not allowed.';
$_['text_preview_error'] = 'Unable to open image.';
$_['text_scan_tree'] = 'Entire folder tree';
$_['text_scan_folder'] = 'Current folder only';
$_['text_scan_cancel'] = 'Stop scan';
$_['text_scan_progress'] = 'Checked: %d / %d images';
$_['text_scan_partial'] = 'Scan incomplete. Some images or reference sources could not be checked. No files are removed.';
$_['text_scan_unused_total'] = 'Candidates: %d · Unverified: %d';
$_['text_scan_candidate'] = 'No known links';
$_['text_scan_unverified'] = 'Unverified';
$_['text_scan_exact_duplicates'] = 'Exact byte-for-byte copies, regardless of filename or folder. Re-encoded or resized copies may differ.';
$_['text_scan_issue_columns'] = 'Database column limit reached.';
$_['text_scan_issue_db_time'] = 'Database time limit reached.';
$_['text_scan_issue_db_read'] = 'Some database fields could not be read.';
$_['text_scan_issue_sources'] = 'Some source files or folders were unavailable.';
$_['text_scan_issue_budget'] = 'Source-file scan limit reached.';

$_['button_find_similar'] = 'Find visually similar images';

$_['error_scan_revision'] = 'Image Manager files are out of sync. Replace the controller, template and language files; refresh Modifications, clear Twig/OPcache and reopen the manager (FM7).';

$_['error_scan_continue'] = 'Could not continue the reference scan. The remaining files are unverified.';

$_['error_scan_visual_unavailable'] = 'Visual scanning requires PHP GD.';

$_['text_scan_database_stage'] = 'Database references';

$_['text_scan_sources_stage'] = 'Site source references';

$_['text_scan_comparing'] = 'Comparing visual fingerprints…';

$_['text_scan_similar_count'] = 'Similar image pairs: %d';

$_['text_scan_similar_note'] = 'Potential visual matches, including resized and re-encoded copies. Review the images; no files are removed. Unsupported files are marked as unverified.';

$_['text_scan_result_limit'] = 'Showing %d of %d pairs.';

$_['text_scan_issue_missing'] = 'Some images disappeared or could not be opened.';

$_['text_scan_issue_ambiguous'] = 'A bare filename or cached thumbnail may refer to another file with the same name. Such matches require review.';

$_['text_scan_visual_skipped'] = 'Images not compared: %d.';

$_['text_scan_select_all'] = 'Select all candidates';
$_['text_scan_clear_selection'] = 'Clear selection';
$_['text_scan_selected'] = 'Selected: %d';
$_['text_scan_keep_copy'] = 'Keep at least one remaining file in every exact duplicate group.';
$_['text_trash_batch_confirm'] = 'Move %d selected images to recoverable trash? Each file will be checked again; referenced and unverified files will be skipped.';
$_['text_trash_batch_result'] = 'Moved: %d · Blocked: %d · Processed: %d / %d';
$_['text_scan_file_changed'] = 'File changed since verification; run the check again.';
