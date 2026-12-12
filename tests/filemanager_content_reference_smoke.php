<?php
// Synthetic shop fixture exercising the real controller and filesystem scan.
// No live shop data or credentials are required.
$root = sys_get_temp_dir() . '/cc-fm-content-' . bin2hex(random_bytes(6));
foreach (['image/catalog/demo','catalog/view/theme/unishop2/template/common','catalog/view/javascript','catalog/controller','catalog/model','catalog/language','modification/catalog/view/theme'] as $dir) {
    mkdir($root . '/' . $dir, 0700, true);
}
define('DIR_IMAGE', $root . '/image/');
define('DIR_CATALOG', $root . '/catalog/');
define('DIR_MODIFICATION', $root . '/modification/');
define('DB_PREFIX', 'oc_');
class Controller { public $db, $user, $request, $response, $language, $load, $log; }
if (!function_exists('utf8_strtolower')) { function utf8_strtolower($value) { return mb_strtolower($value, 'UTF-8'); } }
require dirname(__DIR__) . '/upload/admin/controller/common/filemanager.php';
function contentCheck($value, $message) { if (!$value) { throw new RuntimeException($message); } }
function contentCall($c, $name, ...$args) { return (new ReflectionMethod($c, $name))->invoke($c, ...$args); }
class ContentFixtureDB {
    public array $values = [
        'oc_uni_setting'=>['data'=>'{"footer":{"payment":["catalog/demo/payment.png"]}}'],
        'oc_information_description'=>['description'=>'<img src="/image/catalog/demo/My%20photo.JPG">'],
        'oc_review'=>['images'=>'["catalog/demo/review.png"]'],
        'oc_user'=>['image'=>'catalog/demo/avatar.png'],
        'oc_module'=>['setting'=>'{"html":"<img src=\"image/catalog/demo/module.png\">"}']
    ];
    public bool $fail = false;
    public function escape($s) { return addslashes($s); }
    public function query($sql) {
        if ($this->fail) { throw new RuntimeException('Simulated DB failure'); }
        if (strpos($sql, 'information_schema.COLUMNS') !== false) {
            $rows = [];
            if (strpos($sql, 't.ENGINE') !== false) { return (object)['rows'=>[]]; }
            foreach ($this->values as $table=>$fields) {
                foreach (array_keys($fields) as $column) { $rows[]=['TABLE_NAME'=>$table,'COLUMN_NAME'=>$column]; }
            }
            return (object)['rows'=>$rows];
        }
        if (!preg_match('/ FROM \x60(oc_[a-z_]+)\x60$/', $sql, $table)) { throw new RuntimeException('Unexpected fixture SQL'); }
        preg_match_all('/COALESCE\(SUM\(CASE WHEN (.*?) THEN 1 ELSE 0 END\),0\) AS (r\d+)/', $sql, $expressions, PREG_SET_ORDER);
        $row = [];
        foreach ($expressions as $expression) {
            $row[$expression[2]] = 0;
            preg_match_all("/LOCATE\\('((?:\\\\.|[^'])*)', LOWER\\(\x60([a-z_]+)\x60\\)\\) > 0/", $expression[1], $terms, PREG_SET_ORDER);
            foreach ($terms as $term) {
                $value = $this->values[$table[1]][$term[2]] ?? '';
                if (strpos(utf8_strtolower($value), stripslashes($term[1])) !== false) { $row[$expression[2]] = 1; break; }
            }
        }
        return (object)['row'=>$row];
    }
}
$c = new ControllerCommonFileManager();
$c->db = new ContentFixtureDB();
$c->user = new class { public function hasPermission($kind,$route) { return true; } };
$c->load = new class { public function language($route) {} };
$c->language = new class { public function get($key) { return $key; } };
$c->request = (object)['server'=>['REQUEST_METHOD'=>'POST'],'post'=>[]];
$c->response = new class { public array $json = []; public function addHeader($value) {} public function setOutput($value) { $this->json = json_decode($value,true); } };
$c->log = new class { public function write($value) {} };
try {
    $names = ['payment.png','My photo.JPG','review.png','avatar.png','module.png','footer.png','script.png','ocmod.png','page.png','free.png'];
    $paths = array_map(static function ($name) { return 'catalog/demo/' . $name; }, $names);
    foreach ($paths as $path) { file_put_contents(DIR_IMAGE . $path, 'fixture'); }
    file_put_contents(DIR_CATALOG . 'view/theme/unishop2/template/common/footer.twig', '<img src="image/catalog/demo/footer.png">');
    file_put_contents(DIR_CATALOG . 'view/javascript/custom.js', 'const logo="image/catalog/demo/script.png";');
    file_put_contents(DIR_MODIFICATION . 'catalog/view/theme/footer.twig', '<img src="image/catalog/demo/ocmod.png">');
    file_put_contents($root . '/custom.html', '<img src="image/catalog/demo/page.png">');
    $audit = contentCall($c, 'contentReferenceAudit', $paths);
    contentCheck($audit['complete'], 'Fixture audit complete');
    foreach (array_slice($paths,0,-1) as $path) { contentCheck(isset($audit['matched'][$path]), 'Protected reference: ' . $path); }
    contentCheck(!isset($audit['matched'][end($paths)]), 'Unrelated image is not matched');
    $c->request->post = ['path'=>[$paths[0]],'force'=>1];
    $c->delete();
    contentCheck($c->response->json['error'] === 'error_content_image_used' && is_file(DIR_IMAGE . $paths[0]), 'Force cannot remove referenced image');
    $c->db->fail = true;
    $c->request->post = ['path'=>[end($paths)],'force'=>1];
    $c->delete();
    contentCheck($c->response->json['error'] === 'error_content_audit_incomplete' && is_file(DIR_IMAGE . end($paths)), 'Failed audit blocks deletion');
    $c->db->fail = false;
    if (function_exists('symlink') && @symlink(DIR_CATALOG . 'view', DIR_CATALOG . 'view/alias')) {
        $audit = contentCall($c, 'contentReferenceAudit', [end($paths)]);
        contentCheck(!$audit['complete'], 'Unscanned symlink means incomplete audit');
        unlink(DIR_CATALOG . 'view/alias');
    }
    echo "PASS content references, UniShop settings, HTML, review, avatar, effective OCMOD and fail-closed deletion\n";
} finally {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $entry) { if ($entry->isLink() || !$entry->isDir()) { unlink($entry->getPathname()); } else { rmdir($entry->getPathname()); } }
    rmdir($root);
}
