<?php
declare(strict_types=1);

$root = dirname(__DIR__);
require $root . '/upload/system/engine/controller.php';
require $root . '/upload/admin/controller/tool/codecart_core.php';

$base = sys_get_temp_dir() . '/cc-payment-' . bin2hex(random_bytes(8)) . '/';
define('DIR_CATALOG', $base . 'catalog/');
define('DIR_MODIFICATION', $base . 'modification/');
$controller = new ReflectionClass(ControllerToolCodeCartCore::class);
$instance = $controller->newInstanceWithoutConstructor();
$check = $controller->getMethod('legacyPaymentFiles');
$files = ['catalog/model/extension/payment/divido.php', 'modification/catalog/controller/extension/payment/divido.php'];
$other = 'catalog/model/extension/payment/other.php';
try {
    foreach ($files as $path) {
        mkdir(dirname($base . $path), 0700, true);
        file_put_contents($base . $path, 'fixture');
    }
    file_put_contents($base . $other, 'unrelated');
    if ($check->invoke($instance) !== $files) { throw new RuntimeException('Unexpected legacy payment file list'); }
    foreach ($files as $path) {
        if (file_get_contents($base . $path) !== 'fixture') { throw new RuntimeException('File changed'); }
        unlink($base . $path);
    }
    if ($check->invoke($instance) !== [] || !is_file($base . $other)) { throw new RuntimeException('Unrelated file flagged or removed'); }
} finally {
    foreach (array_merge($files, [$other]) as $path) {
        if (is_file($base . $path)) { unlink($base . $path); }
    }
    foreach ($files as $path) {
        for ($dir = dirname($base . $path); $dir !== rtrim($base, '/'); $dir = dirname($dir)) {
            if (is_dir($dir)) { rmdir($dir); }
        }
    }
    if (is_dir($base)) { rmdir($base); }
}
echo "PASS read-only legacy payment checks\n";
