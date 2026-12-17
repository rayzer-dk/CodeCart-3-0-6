<?php
$_['heading_title']      = 'Search queries';
$_['text_home']          = 'Home';
$_['text_help'] = 'Historical search statistics. No results means searches that returned no products even after attempted correction. With results counts searches that returned products, not clicks or purchases. Filter by language and store. Catalog updates do not change old counters. Data is retained for 90 days; IP addresses are not recorded.';
$_['text_filter_all']    = 'All queries';
$_['text_filter_zero']   = 'No results';
$_['text_days']          = 'days';
$_['text_no_results']    = 'No data yet.';
$_['text_cleared']       = 'Search query statistics cleared.';
$_['text_clear_confirm'] = 'Delete all search statistics for the selected store? Settings and index remain unchanged.';
$_['text_pagination']    = 'Showing %d to %d of %d (%d Pages)';
$_['date_format_short']  = 'd/m/Y';
$_['button_clear']       = 'Clear selected store statistics';
$_['column_query']       = 'Query';
$_['column_searches'] = 'Total searches';
$_['column_zero'] = 'Searches without products';
$_['column_corrected'] = 'After query correction';
$_['column_last']        = 'Last seen';

$_['heading_search_settings'] = 'Smart search settings';
$_['text_search_store'] = 'Store';
$_['text_search_index'] = 'Use the search index';
$_['text_search_index_help'] = 'The index is used only after a complete build for this store and language. Native search remains active until then.';
$_['text_search_attributes'] = 'Include product attributes';
$_['text_search_attributes_help'] = 'Match words across product titles and attribute names or values. Requires an enabled, completed index.';
$_['text_search_synonyms'] = 'Synonyms by language';
$_['text_search_synonyms_help'] = 'One equivalent-word group per line separated by commas, e.g. pump, waterpump, pompa. Single words only; the original query is preserved.';
$_['text_search_index_ready'] = 'Index ready';
$_['text_search_index_needed'] = 'Rebuild required';
$_['text_search_index_count'] = 'Products indexed';
$_['text_search_rebuild_warning'] = 'Rebuild after bulk imports or edits to products or attributes. Processing runs in batches of up to 100 products without blocking native search.';
$_['button_search_save'] = 'Save search settings';
$_['button_search_rebuild'] = 'Rebuild index';
$_['text_search_saved'] = 'Search settings saved.';
$_['text_search_permission'] = 'You do not have permission to change search settings.';
$_['text_search_too_long'] = 'Synonym dictionary exceeds 6000 bytes.';

$_['column_found'] = 'Searches with products';
$_['text_all_languages'] = 'All languages';
$_['text_report_language'] = 'Search language';

$_['column_language'] = 'Storefront language';
$_['button_rebuild_all'] = 'Rebuild all indexes';
$_['text_rebuild_all_help'] = 'Save settings, then rebuild all language indexes. Keep this page open until ready. Translated titles are searchable without an index; a ready index with attribute search enabled expands results. Catalog changes may require rebuilding.';

$_['text_report_counts'] = 'All counts are searches, not products. After correction counts successful searches after automatic query correction; these are already included in searches with products. Rebuilding the index does not change history.';

$_['text_search_auto'] = 'Automatic index updates via Cron';
$_['text_search_auto_help'] = 'After saving, server Cron processes one batch of up to 100 products per run, only for unfinished or stale indexes. Server Cron is required; you may close this page.';
