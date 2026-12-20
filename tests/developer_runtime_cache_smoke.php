<?php
// Verify the actual runtime cache action against isolated temporary directories.
$root = sys_get_temp_dir() . '/cc-developer-cache-' . bin2hex(random_bytes(6));
define('DIR_CACHE', $root . '/system/');
define('DIR_IMAGE', $root . '/images/');
mkdir(DIR_CACHE . 'template', 0700, true);
mkdir(DIR_IMAGE . 'cache/catalog', 0700, true);
mkdir(DIR_IMAGE . 'catalog', 0700, true);
file_put_contents(DIR_CACHE . 'cache.test', 'system');
file_put_contents(DIR_CACHE . 'template/test.php', 'twig');
file_put_contents(DIR_IMAGE . 'cache/catalog/product-220x230-v1-1.jpg', 'derivative');
file_put_contents(DIR_IMAGE . 'catalog/product.jpg', 'original');

class Controller {
    public $load, $user, $response, $cache, $log, $language;
}
require dirname(__DIR__) . '/upload/admin/controller/common/developer.php';
function ensureCacheTest(bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}
$c = new ControllerCommonDeveloper();
$c->load = new class { public function language($route) {} };
$c->user = new class { public function hasPermission($type,$route) { return true; } };
$c->response = new class { public $output; public function addHeader($header) {} public function setOutput($output) { $this->output=$output; } };
$c->cache = new class { public $deleted; public function delete($key) { $this->deleted=$key; } };
$c->log = new class { public function write($message) {} };
$c->language = new class { public function get($key) { return $key === 'text_cache' || $key === 'text_img_cache' ? '%s cleared' : $key; } };
try {
    $c->allcache();
    ensureCacheTest($c->cache->deleted === '*', 'System cache cleared');
    ensureCacheTest(!is_file(DIR_CACHE . 'cache.test') && !is_file(DIR_CACHE . 'template/test.php'), 'System and template files cleared');
    ensureCacheTest(is_file(DIR_IMAGE . 'cache/catalog/product-220x230-v1-1.jpg'), 'Routine clear retains public resized image');
    ensureCacheTest(is_file(DIR_IMAGE . 'catalog/product.jpg'), 'Original image retained');
    $c->imgcache();
    ensureCacheTest(!is_file(DIR_IMAGE . 'cache/catalog/product-220x230-v1-1.jpg'), 'Explicit image clear still works');
    ensureCacheTest(is_file(DIR_IMAGE . 'catalog/product.jpg'), 'Explicit clear never deletes original');
    echo "Developer runtime cache checks passed.\n";
} finally {
    $c->deldir($root);
}
