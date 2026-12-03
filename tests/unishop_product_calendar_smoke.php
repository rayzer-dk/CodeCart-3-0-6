<?php
declare(strict_types=1);

$root = dirname(__DIR__) . '/upload/';
require $root . 'system/engine/registry.php';
require $root . 'system/engine/controller.php';
require $root . 'system/library/config.php';
require $root . 'system/library/document.php';
require $root . 'catalog/controller/product/product.php';

$directory = sys_get_temp_dir() . '/codecart-calendar-' . bin2hex(random_bytes(6)) . '/';
define('DIR_TEMPLATE', $directory);
$theme = $directory . 'unishop2/';
mkdir($theme . 'template/product', 0700, true);
mkdir($theme . 'js/datetimepicker/moment', 0700, true);
$files = array(
    'template/product/product.twig',
    'js/datetimepicker/moment/moment.min.js',
    'js/datetimepicker/bootstrap-datetimepicker.min.js'
);
foreach ($files as $file) {
    file_put_contents($theme . $file, 'Fixture');
}

$method = new ReflectionMethod(ControllerProductProduct::class, 'addOptionCalendarAssets');
$assets = static function (string $themeName, bool $dateOption, string $defaultDirectory = 'default') use ($method): Document {
    $registry = new Registry();
    $config = new Config();
    $config->set('config_theme', $themeName);
    $config->set('theme_default_directory', $defaultDirectory);
    $registry->set('config', $config);
    $document = new Document();
    $registry->set('document', $document);
    $method->invoke(new ControllerProductProduct($registry), $dateOption);
    return $document;
};
$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
};
$assertNative = static function (Document $document, string $context) use ($check): void {
    $scripts = array_values($document->getScripts());
    $styles = array_values($document->getStyles());
    $check(count($scripts) === 2 && str_contains($scripts[0], '/calendar-locales.js') && str_contains($scripts[1], '/codecart-native-datetimepicker.js'), $context . ': missing native calendar scripts');
    $check(count($styles) === 1 && str_contains($styles[0]['href'], '/codecart-native-datetimepicker.css'), $context . ': missing native calendar stylesheet');
};
try {
    foreach (array('codecart', 'default', 'third_party') as $themeName) {
        $assertNative($assets($themeName, true), $themeName);
    }
    foreach (array($assets('unishop2', true), $assets('default', true, 'unishop2')) as $document) {
        $check(!$document->getScripts() && !$document->getStyles(), 'A complete UniShop2 product template already supplies its calendar');
    }
    $document = $assets('codecart', false);
    $check(!$document->getScripts() && !$document->getStyles(), 'A product without date/time options must not load a calendar');
    foreach ($files as $file) {
        unlink($theme . $file);
        $assertNative($assets('unishop2', true), 'Missing ' . $file);
        file_put_contents($theme . $file, 'Fixture');
    }
} finally {
    foreach ($files as $file) {
        if (is_file($theme . $file)) {
            unlink($theme . $file);
        }
    }
    rmdir($theme . 'js/datetimepicker/moment');
    rmdir($theme . 'js/datetimepicker');
    rmdir($theme . 'js');
    rmdir($theme . 'template/product');
    rmdir($theme . 'template');
    rmdir($theme);
    rmdir($directory);
}
echo "PASS: one theme owns the product calendar, with a fallback for incomplete UniShop2 installs.\n";
