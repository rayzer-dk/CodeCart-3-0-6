<?php
declare(strict_types=1);
// Only temporary fixtures. Every monitored language flag must be checked.
require dirname(__DIR__) . '/upload/system/library/codecart/src/FileIntegrity.php';
$root = sys_get_temp_dir() . '/cc-integrity-flags-' . bin2hex(random_bytes(6));
mkdir($root . '/system/config', 0700, true);
define('DIR_SYSTEM', $root . '/system/');
$files = array(
    'catalog/language/en-gb/en-gb.png' => 'locale variant',
    'admin/language/uk-ua/uk-ua.png' => 'locale variant',
    'catalog/language/ru-ru/ru-ru.png' => null,
    'catalog/language/en-gb/other.png' => 'modified',
    'catalog/language/en-gb/en-gb.php' => 'modified executable',
    'system/core.php' => 'original'
);
try {
    $manifest = array('files'=>array());
    foreach ($files as $name=>$content) {
        $manifest['files'][$name] = hash('sha256', 'original');
        if ($content === null) { continue; }
        $target = $root . '/' . $name;
        if (!is_dir(dirname($target))) { mkdir(dirname($target), 0700, true); }
        file_put_contents($target, $content);
    }
    file_put_contents(DIR_SYSTEM . 'config/codecart_integrity.json', json_encode($manifest, JSON_THROW_ON_ERROR));
    $check = (new \CodeCart\Core\FileIntegrity(null))->check();
    if ($check['status'] !== 'warning' || $check['checked'] !== 6 || $check['changed'] !== 4 || $check['missing'] !== 1 ||
        array_column($check['items'], 'file') !== array('catalog/language/en-gb/en-gb.png','admin/language/uk-ua/uk-ua.png','catalog/language/ru-ru/ru-ru.png','catalog/language/en-gb/other.png','catalog/language/en-gb/en-gb.php')) {
        throw new RuntimeException('Changed and missing flags must be reported: ' . json_encode($check));
    }
    foreach ($files as $name => $content) {
        $target = $root . '/' . $name;
        if (!is_dir(dirname($target))) { mkdir(dirname($target), 0700, true); }
        file_put_contents($target, 'original');
    }
    $check = (new \CodeCart\Core\FileIntegrity(null))->check();
    if ($check['status'] !== 'ok' || $check['checked'] !== 6) { throw new RuntimeException('Restored files must match the release'); }
    unlink($root . '/system/core.php');
    $check = (new \CodeCart\Core\FileIntegrity(null))->check();
    if ($check['missing'] !== 1) { throw new RuntimeException('Missing executable must remain visible'); }
    echo "PASS: changed and missing locale flags detected; restored files match; missing executable detected.\n";
} finally {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $file) { if ($file->isDir()) { rmdir($file->getPathname()); } else { unlink($file->getPathname()); } }
    rmdir($root);
}
