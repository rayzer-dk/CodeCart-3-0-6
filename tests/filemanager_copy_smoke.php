<?php
// Filesystem and database fault injection for non-destructive image relocation.
$root = sys_get_temp_dir() . '/cc-fm-copy-' . bin2hex(random_bytes(6));
mkdir($root . '/catalog/source,1.0', 0700, true);
mkdir($root . '/catalog/dest', 0700, true);
define('DIR_IMAGE', $root . '/');
define('DB_PREFIX', 'oc_');
class Controller { public $load, $language, $user, $request, $response, $db, $cache, $log; }
if (!function_exists('utf8_strtolower')) { function utf8_strtolower($s) { return mb_strtolower($s, 'UTF-8'); } }
require dirname(__DIR__) . '/upload/admin/controller/common/filemanager.php';
function fmCopyCheck($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }
class ImageCopyDB {
    public array $refs = ['oc_product' => 'catalog/source,1.0/PHOTO.JPG', 'oc_banner_image' => 'catalog/source,1.0/PHOTO.JPG'];
    public array $snapshot = [];
    public string $engine = 'InnoDB';
    public bool $fail = false;
    private int $affected = 0;
    public function escape($s) { return addslashes($s); }
    public function query($sql) {
        if (strpos($sql, 'information_schema.COLUMNS') !== false) {
            return (object)['rows' => array_map(fn($t) => ['TABLE_NAME' => $t, 'ENGINE' => $this->engine], array_keys($this->refs))];
        }
        if (!preg_match("/UPDATE .(oc_[a-z_]+). SET image = '([^']+)' WHERE BINARY image = '([^']+)'/", $sql, $m)) { throw new RuntimeException('Unexpected SQL'); }
        $this->affected = 0;
        if ($this->refs[$m[1]] === $m[3]) { $this->refs[$m[1]] = $m[2]; $this->affected = 1; }
        return true;
    }
    public function countAffected() { return $this->affected; }
    public function beginTransaction() { $this->snapshot = $this->refs; return true; }
    public function commit() { return !$this->fail; }
    public function rollback() { $this->refs = $this->snapshot; return true; }
}
$c = new ControllerCommonFileManager();
$c->load = new class { public function language($route) {} };
$c->language = new class { public function get($key) { return ['text_copied'=>'Copied %d','text_relinked'=>'Copied %d; updated %d'][$key] ?? $key; } };
$c->user = new class { public bool $allowed = true; public function hasPermission($type, $route) { return $this->allowed; } };
$c->request = (object)['server'=>['REQUEST_METHOD'=>'POST'],'post'=>[]];
$c->response = new class { public $json; public function addHeader($s) {} public function setOutput($s) { $this->json = json_decode($s, true); } };
$c->cache = new class { public function delete($key) {} };
$c->log = new class { public function write($s) {} };
$c->db = new ImageCopyDB();
$old = 'catalog/source,1.0/PHOTO.JPG';
file_put_contents(DIR_IMAGE . $old, 'original-image');
function fmCopy($c, $paths, $mode = 'copy', $name = '', $destination = 'dest') {
    $c->request->post = ['path'=>$paths,'mode'=>$mode,'name'=>$name,'destination'=>$destination];
    $c->copyImages();
    return $c->response->json;
}
try {
    $copy = fmCopy($c, [$old]);
    fmCopyCheck(isset($copy['success']) && $copy['paths'] === ['catalog/dest/photo.jpg'], 'Copy successful');
    fmCopyCheck(file_get_contents(DIR_IMAGE . $copy['paths'][0]) === 'original-image' && $c->db->refs['oc_product'] === $old, 'Copy preserves source and references');
    $relink = fmCopy($c, [$old], 'relink');
    fmCopyCheck(isset($relink['success']) && $relink['updated'] === 2 && $relink['paths'] === ['catalog/dest/photo-2.jpg'], 'Relink updates both tables with unique destination');
    fmCopyCheck(is_file(DIR_IMAGE . $old) && $c->db->refs['oc_banner_image'] === $relink['paths'][0], 'Original retained and references updated');
    $new = $relink['paths'][0];
    $c->db->fail = true;
    $fail = fmCopy($c, [$new], 'relink', 'failed');
    fmCopyCheck($fail['error'] === 'error_relink_kept' && $c->db->refs['oc_product'] === $new, 'Failed commit restores references');
    fmCopyCheck(is_file(DIR_IMAGE . $new) && is_file(DIR_IMAGE . 'catalog/dest/failed.jpg'), 'Both files retained on uncertain commit');
    $c->db->fail = false;
    $c->db->engine = 'MyISAM';
    $blocked = fmCopy($c, [$new], 'relink', 'blocked');
    fmCopyCheck(isset($blocked['error']) && !is_file(DIR_IMAGE . 'catalog/dest/blocked.jpg'), 'Nontransactional tables blocked before copy');
    fmCopyCheck(isset(fmCopy($c, ['catalog/dest/../source,1.0/PHOTO.JPG'])['error']), 'Traversal rejected');
    fmCopyCheck(isset(fmCopy($c, [$old], 'copy', '', '../') ['error']), 'Invalid destination rejected');
    $c->user->allowed = false;
    fmCopyCheck(fmCopy($c, [$old])['error'] === 'error_permission', 'Permission checked');
    echo "PASS image copy and reference transaction fault injection\n";
} finally {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $item) { $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); }
    rmdir($root);
}
