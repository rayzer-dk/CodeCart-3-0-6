<?php
// Exercise the real read-only endpoints on a 3,615-file catalog, with fake DB rows.
$root = sys_get_temp_dir() . '/ccp-recursive-scan-' . bin2hex(random_bytes(6));
foreach (['image/catalog/a', 'image/catalog/b/deep', 'catalog/view', 'catalog/controller', 'catalog/model', 'catalog/language'] as $dir) mkdir($root . '/' . $dir, 0700, true);
define('DIR_IMAGE', $root . '/image/');
define('DIR_CATALOG', $root . '/catalog/');
define('DB_PREFIX', 'oc_');
class Controller { public $db, $user, $request, $response, $language, $load, $log; }
if (!function_exists('utf8_strtolower')) { function utf8_strtolower($value) { return strtolower($value); } }
require dirname(__DIR__) . '/upload/admin/controller/common/filemanager.php';
function scanCheck($condition, $message) { if (!$condition) throw new RuntimeException($message); echo "PASS $message\n"; }
class ScanFixtureDB {
    public array $used = [];
    function escape($value) { return addslashes($value); }
    function query($sql) {
        if (str_contains($sql, 'information_schema.COLUMNS')) {
            if (str_contains($sql, 't.ENGINE')) return (object)['rows'=>[['TABLE_NAME'=>'oc_product','ENGINE'=>'InnoDB']]];
            return (object)['rows'=>[['TABLE_NAME'=>'oc_product_description','COLUMN_NAME'=>'description']]];
        }
        if (str_starts_with($sql, 'SELECT DISTINCT image')) {
            $rows = [];
            foreach ($this->used as $path) if (str_contains($sql, "'" . $path . "'")) $rows[]=['image'=>$path];
            return (object)['rows'=>$rows];
        }
        if (str_starts_with($sql, 'SELECT COALESCE')) {
            preg_match_all('/ AS (r\d+)/', $sql, $matches);
            return (object)['row'=>array_fill_keys($matches[1], 0)];
        }
        throw new RuntimeException('Unexpected fixture SQL');
    }
}
try {
    $db = new ScanFixtureDB();
    for ($i=0; $i<3611; $i++) {
        $folder = $i % 2 ? 'a' : 'b/deep';
        $path = sprintf('catalog/%s/used-%04d.jpg', $folder, $i);
        file_put_contents(DIR_IMAGE . $path, 'image fixture ' . $i);
        $db->used[] = $path;
    }
    $copyA='catalog/a/copy-alpha.jpg'; $copyB='catalog/b/deep/renamed-copy.png';
    $free='catalog/free.jpg'; $referenced='catalog/b/deep/template-photo.jpg';
    file_put_contents(DIR_IMAGE . $copyA, 'duplicate bytes');
    file_put_contents(DIR_IMAGE . $copyB, 'duplicate bytes');
    file_put_contents(DIR_IMAGE . $free, 'different bytes'); // equal size but different contents
    file_put_contents(DIR_IMAGE . $referenced, 'template image');
    file_put_contents(DIR_CATALOG . 'view/footer.twig', '<img src="image/' . $referenced . '">');
    $c = new ControllerCommonFileManager(); $c->db=$db;
    $c->user = new class { public bool $allow=true; function hasPermission($kind,$route) {return $this->allow;} };
    $c->load = new class { function language($route) {} };
    $c->language = new class { function get($key) {return $key;} };
    $c->log = new class { function write($message) {} };
    $c->request=(object)['server'=>['REQUEST_METHOD'=>'POST'],'post'=>[]];
    $c->response=new class {public array $json=[]; function addHeader($v){} function setOutput($v){$this->json=json_decode($v,true,512,JSON_THROW_ON_ERROR);} };
    $call=function($method,$post)use($c){$c->request->post=$post;$c->{$method}();return $c->response->json;};
    $inventory=$call('scanInventory',['directory'=>'']);
    scanCheck($inventory['total']===3615 && $inventory['recursive'] && !$inventory['partial'], 'Root inventory covers all 3,615 images without enabling recursive view');
    $folder=$call('scanInventory',['directory'=>'b']);
    scanCheck($folder['total']===0 && !$folder['recursive'], 'Subfolder-only scan excludes deeper folders');
    $tree=$call('scanInventory',['directory'=>'b','scope'=>'tree']);
    scanCheck($tree['total']>1800 && $tree['recursive'], 'Recursive subfolder scan includes deeper folders');
    $all=array_column($inventory['entries'],'path'); $candidates=[]; $count=0;
    foreach(array_chunk($all,50) as $batch){
        $result=$call('unusedImages',['directory'=>'','path'=>$batch]);
        if (isset($result['error']) || !$result['complete'] || $result['partial']) throw new RuntimeException('Unexpected incomplete fixture audit');
        $count+=$result['scanned']; $candidates=array_merge($candidates,$result['files']);
    }
    sort($candidates); $expected=[$copyA,$copyB,$free]; sort($expected);
    scanCheck($count===3615 && $candidates===$expected, 'All 73 batches checked; three unlinked files found, template and DB references excluded');
    $a=$call('duplicateHashes',['directory'=>'','path'=>[$copyA,$free]]);
    $b=$call('duplicateHashes',['directory'=>'','path'=>[$copyB]]);
    scanCheck($a['hashes'][0]['hash']===$b['hashes'][0]['hash'] && $a['hashes'][1]['hash']!==$b['hashes'][0]['hash'], 'Cross-folder, differently named exact copies match across batches; equal size alone is insufficient');
    scanCheck(isset($call('duplicateHashes',['directory'=>'a','path'=>[$copyB]])['error']), 'Sibling paths outside requested scan scope are rejected');
    scanCheck(isset($call('duplicateHashes',['directory'=>'','path'=>['catalog/a/../../outside.jpg']])['error']) || $call('duplicateHashes',['directory'=>'','path'=>['catalog/a/../../outside.jpg']])['partial'], 'Traversal cannot read external files');
    scanCheck(isset($call('unusedImages',['directory'=>'','path'=>array_slice($all,0,51)])['error']), 'Per-request bound enforced');
    unlink(DIR_IMAGE . $copyB);
    $gone=$call('duplicateHashes',['directory'=>'','path'=>[$copyB]]);
    scanCheck($gone['partial'] && $gone['skipped']===1 && !$gone['hashes'], 'Disappearing file explicitly marked unscanned');
    $c->user->allow=false;
    scanCheck(isset($call('scanInventory',['directory'=>''])['error']), 'Permissions enforced');
    scanCheck(is_file(DIR_IMAGE . $copyA) && is_file(DIR_IMAGE . $free), 'Reports never move or delete files');
} finally {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) { if($e->isLink()||!$e->isDir()) unlink($e->getPathname()); else rmdir($e->getPathname()); }
    rmdir($root);
}
