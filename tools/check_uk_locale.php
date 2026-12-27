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
// Exact multilingual matching data, not localized UI strings.
// A changed line must be reviewed again; the rest of each file is scanned.
$matchingDataLines = array(
    'system/library/codecart/blackbox_client.php' => array(
        '1740937b8179d59f2f0e63b69ed4331bdbb327a956bb55f8a00df106142d7b0e',
        '14ad7948fa7e0018ae3518eac7ca925a521cc8c857f577f5c336298b0df50fa1'
    ),
    // Merchant attribute aliases used only for matching standard variant axes.
    'system/library/codecart/src/MerchantData.php' => array(
        '634e25cc908f998df9f2f4e557e01fab48af552784fbe898b4e9745eaa0cd67d',
        '1b44d5f3c2dc28c77eb036ee2d7983bce1b7c959d5144607fb77d30e3a92cadf',
        'ad1eb590eabb7876f00bdd5f29bce02013044843ec26e57d946418eae1d68df1',
        'ead758def220265875f905f4a9d4883b7525bcf40713de42aefe72ee89487289'
    )
);
// The separately SHA-256 verified official CKEditor locale is itself a language pack.
$vendorLocaleHashes = array(
    'admin/view/javascript/editor/ckeditor5/v49.2.1/translations/uk.umd.js' =>
        'cf7ac872c56f6beee9ce6c52dee9a35088864ed942aa798b523ba331c5f5f141'
);
$violations = array();
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($it as $file) {
    if (!$file->isFile()) continue;
    $ext = strtolower($file->getExtension());
    if (!in_array($ext, array('php','twig','js'), true)) continue;
    $path = str_replace('\\','/', substr($file->getPathname(), strlen($root) + 1));
    if (in_array($path, $allowedFiles, true)) continue;
    // Only the exact reviewed translation artifact is recognized, never a complete directory.
    if (isset($vendorLocaleHashes[$path]) && hash_equals($vendorLocaleHashes[$path], (string)hash_file('sha256', $file->getPathname()))) continue;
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
        if ($hit && isset($matchingDataLines[$path]) && in_array(hash('sha256', trim($line)), $matchingDataLines[$path], true)) continue;
        if ($hit) $violations[] = $path . ':' . ($lineNo + 1) . ':' . trim($line);
    }
}
if ($violations) {
    fwrite(STDERR, "Hardcoded Ukrainian UI text found outside uk-ua language files:\n" . implode("\n", $violations) . "\n");
    exit(1);
}
echo "PASS: no hardcoded Ukrainian UI text found in first-party PHP/Twig/JS.\n";
