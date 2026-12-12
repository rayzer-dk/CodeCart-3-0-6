<?php
$root = sys_get_temp_dir() . '/ccp-flat-' . bin2hex(random_bytes(6));
mkdir($root . '/nested/deeper', 0700, true);
file_put_contents($root . '/root.png', 'fixture');
file_put_contents($root . '/nested/second.jpg', 'fixture');
file_put_contents($root . '/nested/deeper/third.webp', 'fixture');
file_put_contents($root . '/nested/deeper/.hidden.jpg', 'fixture');
file_put_contents($root . '/nested/deeper/ignore.txt', 'fixture');
class Controller {}
if (!function_exists('utf8_strtolower')) { function utf8_strtolower($value) { return strtolower($value); } }
require dirname(__DIR__) . '/upload/admin/controller/common/filemanager.php';
try {
    $controller = new ControllerCommonFileManager();
    $list = new ReflectionMethod($controller, 'listImageEntries');
    list($directories, $files, $partial) = $list->invoke($controller, $root, '', false);
    if (count($directories) !== 1 || count($files) !== 1 || $partial) throw new RuntimeException('Direct folder listing failed');
    list($directories, $files, $partial) = $list->invoke($controller, $root, '', true);
    if ($directories || count($files) !== 3 || $partial) throw new RuntimeException('Flat recursive listing failed');
    list($directories, $files) = $list->invoke($controller, $root, 'third', true);
    if ($directories || count($files) !== 1 || basename($files[0]) !== 'third.webp') throw new RuntimeException('Recursive search failed');
    echo "PASS flat recursive image listing and literal filtering\n";
} finally {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry) { $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname()); }
    rmdir($root);
}
