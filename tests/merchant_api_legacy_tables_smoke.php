<?php
// Missing optional legacy tables must never trigger a SELECT or write against absent storage.
define('DB_PREFIX','oc_');
class Model { public $db; public $config; }
$catalog = ($argv[1] ?? '') === 'catalog';
require __DIR__.'/../upload/'.($catalog?'catalog':'admin').'/model/extension/feed/google_base.php';
class LegacyFixtureDb {
    public array $tables = [];
    public array $queries = [];
    function escape($v){ return addslashes($v); }
    function query($sql){
        $this->queries[]=$sql;
        if (str_contains($sql,'information_schema.TABLES')) {
            preg_match("/TABLE_NAME = '([^']+)'/",$sql,$m);
            return (object)['row'=>['total'=>in_array($m[1]??'', $this->tables,true)?1:0]];
        }
        if (str_contains($sql,'category_path')) {
            return (object)['num_rows'=>str_contains($sql,"category_id = '7'")?1:0,'row'=>['google_product_category_id'=>'111']];
        }
        foreach (['oc_google_base_category_to_category','oc_google_base_category'] as $name) {
            if (preg_match('/\b'.preg_quote($name,'/').'\b/',$sql) && !in_array($name,$this->tables,true)) {
                if (str_contains($sql,'CREATE TABLE IF NOT EXISTS')) {$this->tables[]=$name; continue;}
                throw new RuntimeException('Missing table '.$name);
            }
        }
        return (object)['rows'=>[],'row'=>['total'=>0]];
    }
}
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
$m=new ModelExtensionFeedGoogleBase();
$m->db=new LegacyFixtureDb();
$m->config=new class {function get($key){return 1;}};
if ($catalog) {
    check($m->getGoogleProductCategoryId(7)==='111','native category independent of absent legacy storage');
    check($m->getGoogleProductCategoryId(8)==='','absent fallback returns empty');
    check($m->getCategories()===[],'catalog legacy list does not query missing mapping');
    echo "PASS native category ID and missing legacy fallback.\n";
    exit;
}
check($m->getCategories()===[], 'missing tables return empty list');
check($m->getTotalCategories()===0, 'missing tables return zero count');
check($m->getGoogleBaseCategories(['filter_name'=>'pump'])===[], 'missing taxonomy returns empty autocomplete');
check($m->addCategory(['category_id'=>1,'google_base_category_id'=>2])===false,'optional absent mapping cannot be written');
check($m->deleteCategory(1)===false,'optional absent mapping cannot be deleted');
check(count($m->db->queries)===2,'absence checked once per request, no writes');
$m->install();
check($m->legacyReady(),'explicit install creates optional tables');
$m->install();
check($m->addCategory(['category_id'=>1,'google_base_category_id'=>2])===true,'existing legacy mapping write works');
check($m->deleteCategory(1)===true,'existing mapping delete works');
check($m->getCategories()===[] && $m->getTotalCategories()===0,'existing mapping list works');
echo "PASS optional legacy mapping: missing, install twice, explicit writes and read paths.\n";
