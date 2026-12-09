<?php
$root = realpath(__DIR__ . '/../upload');
if (!$root) { fwrite(STDERR, "upload directory not found\n"); exit(2); }
$allowedParts = array('language','vendor');
$allowedFiles = array(
    'system/library/codecart/migration.php',
    'admin/controller/common/filemanager.php',
    'admin/view/javascript/codecart-admin-ui.js',
    'system/helper/general.php',
    'system/library/codecart/src/RelationLayer.php',
    // Exact legacy extension title matching data; never rendered as UI.
    'system/library/codecart/src/LanguagePrefixConflict.php',
    // Multilingual search synonym dictionaries (matching data, not rendered UI text).
    'admin/model/search/settings.php',
    'admin/controller/search/search.php'
);
$thirdPartyParts = array('summernote/lang','jquery/datetimepicker/moment','font-awesome','bootstrap','codemirror','select2');
$needles = array(
    'Зберегти','Видалити','Додати','Копіювати','Пошук','Переглянути','Оновити','Завантажити','Закрити','Далі','Обрати','Відкрити','Поділитися',
    'Показати','Прибрати','Редагувати','Згорнути','Розгорнути','У кошику','Змінити тему','Відділення','Повідомити','Замовити','Поставити запитання',
    'Умови доставки','Інструкція','Важлива інформація','Таблиця розмірів','Жіночі розміри','Чоловічі розміри'
);
// Exact external BlackBox protocol recognition expressions, not localized UI strings.
 // A changed expression must be reviewed again; the rest of the client is still scanned.
$protocolPatternLines = array(
    'system/library/codecart/blackbox_client.php' => array(
        '1740937b8179d59f2f0e63b69ed4331bdbb327a956bb55f8a00df106142d7b0e',
        '14ad7948fa7e0018ae3518eac7ca925a521cc8c857f577f5c336298b0df50fa1'
    )
);
$violations = array();
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($it as $file) {
    if (!$file->isFile()) continue;
    $ext = strtolower($file->getExtension());
    if (!in_array($ext, array('php','twig','js'), true)) continue;
    $path = str_replace('\\','/', substr($file->getPathname(), strlen($root) + 1));
    if (in_array($path, $allowedFiles, true)) continue;
    $skip = false;
    foreach ($allowedParts as $part) { if (strpos('/' . $path . '/', '/' . $part . '/') !== false) { $skip = true; break; } }
    if ($skip) continue;
    foreach ($thirdPartyParts as $part) { if (strpos($path, $part) !== false) { $skip = true; break; } }
    if ($skip || substr($path, -7) === '.min.js') continue;
    $lines = @file($file->getPathname());
    if (!is_array($lines)) continue;
    foreach ($lines as $lineNo => $line) {
        $hit = preg_match('/[ІЇЄҐіїєґ]/u', $line);
        if (!$hit) {
            foreach ($needles as $needle) { if (strpos($line, $needle) !== false) { $hit = true; break; } }
        }
        if ($hit && isset($protocolPatternLines[$path]) && in_array(hash('sha256', trim($line)), $protocolPatternLines[$path], true)) continue;
        if ($hit) $violations[] = $path . ':' . ($lineNo + 1) . ':' . trim($line);
    }
}
if ($violations) {
    fwrite(STDERR, "Hardcoded Ukrainian UI text found outside uk-ua language files:\n" . implode("\n", $violations) . "\n");
    exit(1);
}
echo "PASS: no hardcoded Ukrainian UI text found in first-party PHP/Twig/JS.\n";
