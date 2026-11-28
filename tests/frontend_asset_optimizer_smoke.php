<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$temporary = sys_get_temp_dir() . '/codecart-frontend-' . bin2hex(random_bytes(8));
$relative = 'catalog/view/javascript/codecart/modules/native-modules';
$directory = $temporary . '/' . dirname($relative);
mkdir($directory, 0700, true);
mkdir($temporary . '/system', 0700);
mkdir($temporary . '/cache', 0700);
define('DIR_SYSTEM', $temporary . '/system/');
define('DIR_CACHE', $temporary . '/cache/');
require $root . '/upload/system/library/codecart/src/MinifiedAsset.php';
require $root . '/upload/system/library/codecart/src/StorefrontAssetOptimizer.php';

$config = new class {
    public $css = false;
    public $js = false;
    public function get($key) {
        return $key === 'codecart_storefront_minify_css_status' ? $this->css
            : ($key === 'codecart_storefront_minify_js_status' ? $this->js : false);
    }
};

function checkAsset($expected, $actual, string $label): void {
    if ($expected !== $actual) {
        throw new RuntimeException($label . ': expected ' . $expected . ', got ' . $actual);
    }
}

try {
    foreach (['js', 'css'] as $ext) {
        foreach (['.' . $ext, '.min.' . $ext] as $suffix) {
            if (!copy($root . '/upload/' . $relative . $suffix, $temporary . '/' . $relative . $suffix)) {
                throw new RuntimeException('Missing QA asset ' . $suffix);
            }
        }
    }

    $urlJs = $relative . '.js?v=legacy#fragment';
    $urlCss = $relative . '.css?v=legacy';
    $minJs = $relative . '.min.js?v=legacy#fragment';
    $minCss = $relative . '.min.css?v=legacy';
    $optimizer = new \CodeCart\Core\StorefrontAssetOptimizer($config);
    checkAsset($urlJs, $optimizer->scripts([$urlJs])[0], 'JS disabled');
    checkAsset($urlCss, $optimizer->styles([['href' => $urlCss]])[0]['href'], 'CSS disabled');

    $config->js = true;
    $optimizer = new \CodeCart\Core\StorefrontAssetOptimizer($config);
    checkAsset($minJs, $optimizer->scripts([$urlJs])[0], 'JS enabled');
    checkAsset($urlCss, $optimizer->styles([['href' => $urlCss]])[0]['href'], 'CSS remains disabled');
    $config->css = true;
    $optimizer = new \CodeCart\Core\StorefrontAssetOptimizer($config);
    checkAsset($minCss, $optimizer->styles([['href' => $urlCss]])[0]['href'], 'CSS enabled');
    $external = 'https://example.invalid/' . $urlJs;
    checkAsset($external, $optimizer->scripts([$external])[0], 'External module unchanged');
    checkAsset($minJs, $optimizer->scripts([$minJs])[0], 'Already optimized URL unchanged');

    // Simulate a local modification to an original file and a missing minified sibling.
    file_put_contents($temporary . '/' . $relative . '.js', "\n/* local extension modification */\n", FILE_APPEND);
    clearstatcache(true);
    checkAsset($urlJs, $optimizer->scripts([$urlJs])[0], 'Modified source falls back');
    unlink($temporary . '/' . $relative . '.min.css');
    clearstatcache(true);
    checkAsset($urlCss, $optimizer->styles([['href' => $urlCss]])[0]['href'], 'Missing sibling falls back');
    echo "PASS: native Vite assets, independent flags, legacy URLs and source fallback.\n";
} finally {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($temporary, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $file) {
        if ($file->isDir()) {
            rmdir($file->getPathname());
        } else {
            unlink($file->getPathname());
        }
    }
    rmdir($temporary);
}
