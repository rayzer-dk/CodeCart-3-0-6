<?php
/** Image Manager delete: usage warning and path handling: php tests/filemanager_usage_smoke.php */
$source = (string)file_get_contents(dirname(__DIR__) . '/upload/admin/controller/common/filemanager.php');
$template = (string)file_get_contents(dirname(__DIR__) . '/upload/admin/view/template/common/filemanager.twig');
$failures = array();
$doubled = chr(39) . str_repeat(chr(92), 4) . chr(39);

if (strpos($source, 'countImageUsage') === false || strpos($source, 'error_content_image_used') === false || strpos($source, "post['force']") !== false) {
    $failures[] = 'Deleting a referenced image must be blocked without a force bypass.';
}
if (strpos($source, $doubled) !== false) {
    $failures[] = 'Path separators must be one escaped backslash; the doubled form rejects every delete on Windows hosts.';
}
if (strpos($template, 'ccpDeleteSelected') === false || strpos($template, "json['error']") === false || strpos($template, "name: 'force'") !== false) {
    $failures[] = 'The Image Manager must display the deletion error and never resubmit with force.';
}
foreach (array('en-gb', 'ru-ru', 'uk-ua') as $code) {
    $language = (string)file_get_contents(dirname(__DIR__) . '/upload/admin/language/' . $code . '/common/filemanager.php');
    if (strpos($language, 'text_in_use') === false) {
        $failures[] = 'Missing text_in_use in ' . $code;
    }
}

foreach (array('public function usage()', 'imageUsageGroups', 'folder_breadcrumbs', 'can_modify') as $marker) {
    if (strpos($source, $marker) === false) { $failures[] = 'Missing image manager feature: ' . $marker; }
}
foreach (array('ccp-select-page', 'ccp-image-usage', 'ccp-folder-crumb', 'ccpDeleteSelected()') as $marker) {
    if (strpos($template, $marker) === false) { $failures[] = 'Missing selection or usage control: ' . $marker; }
}
foreach (array('ccp-image-properties-panel', 'ccp-format-tag', 'ccp-list-date', 'data-writable') as $marker) {
    if (strpos($template, $marker) === false) { $failures[] = 'Missing properties display: ' . $marker; }
}
if (strpos($template, '{' . '#filemanager') !== false) {
    $failures[] = 'CSS selector must not open a Twig comment.';
}
if (strpos($source, 'imageUsageRecords') === false || strpos($source, 'LIMIT 20') === false || strpos($template, 'record.href') === false) {
    $failures[] = 'Missing bounded image reference details.';
}
if ($failures) {
    foreach ($failures as $failure) {
        fwrite(STDERR, 'FAIL ' . $failure . "\n");
    }
    exit(1);
}
echo "PASS Image Manager blocks deletion of referenced images\n";
