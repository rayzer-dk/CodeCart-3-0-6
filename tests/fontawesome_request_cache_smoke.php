<?php
declare(strict_types=1);
$root = dirname(__DIR__);
define('DIR_SYSTEM', $root . '/upload/system/');
$cache = sys_get_temp_dir() . '/cc-fa-' . bin2hex(random_bytes(8));
mkdir($cache, 0700);
define('DIR_CACHE', $cache . '/');
define('DIR_CATALOG', $root . '/upload/catalog/');
require DIR_SYSTEM . 'library/codecart/src/FontAwesomeManager.php';
function expect($ok, $message) { if (!$ok) { throw new RuntimeException($message); } }
try {
    $fa = new \CodeCart\Core\FontAwesomeManager('unishop2');
    foreach (array('arrow-rotate-right','cogs','commenting','comments','headphones','microphone','stop','moon-o','question-circle','sun-o','thumbs-o-down','thumbs-o-up','user-circle') as $icon) {
        expect($fa->isSupported($icon), 'Missing Core alias: ' . $icon);
    }
    expect($fa->resolveCatalogMode('auto', false) === 'full', 'Cold cache safely falls back');
    expect($fa->unresolvedPlaceholderCss(null, false) === '', 'No recursive scan for placeholders');
    expect(glob(DIR_CACHE . '*.json') === array(), 'Cold storefront must not scan');
    $method = new ReflectionMethod($fa, 'cacheFile');
    $path = $method->invoke($fa);
    file_put_contents($path, json_encode(array('format'=>3,'unknown'=>array(),'occurrences'=>array(),'scanner_error'=>'')));
    expect($fa->resolveCatalogMode('auto', false) === 'core', 'Valid cached Core result');
    $fa->warmCatalogCache();
    expect(!is_file($path . '.lock'), 'Valid cache skips maintenance lock and scan');
    file_put_contents($path, json_encode(array('format'=>3,'unknown'=>array('foo'),'occurrences'=>array(),'scanner_error'=>'')));
    expect($fa->resolveCatalogMode('auto', false) === 'full', 'Unknown icon preserves Full fallback');
    touch($path, time() - 90000); clearstatcache();
    expect($fa->resolveCatalogMode('auto', false) === 'full', 'Expired result falls back without scan');
    expect($fa->resolveCatalogMode('core', false) === 'core', 'Explicit setting remains intact');
    $held = fopen($path . '.lock', 'c');
    flock($held, LOCK_EX);
    $fa->warmCatalogCache();
    expect($fa->resolveCatalogMode('auto', false) === 'full', 'Concurrent maintenance never blocks or changes stale cache');
    fclose($held);
    echo "Font Awesome request cache smoke passed.\n";
} finally {
    foreach (glob(DIR_CACHE . '*') ?: array() as $file) { unlink($file); }
    rmdir($cache);
}
