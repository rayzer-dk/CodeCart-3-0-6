<?php
require_once __DIR__.'/../upload/system/library/codecart/src/ProductVariants.php';
require_once __DIR__.'/../upload/system/library/codecart/src/MerchantData.php';
use CodeCart\Core\ProductVariants;
define('DB_PREFIX','oc_');
$db = new class {
    public array $queries=[];
    public array $rows=[];
    public function query($sql) { $this->queries[]=$sql; return (object)['rows'=>$this->rows]; }
};
$config = new class {
    public $enabled=false;
    public function get($key) { return ['codecart_variants_status'=>$this->enabled,'config_store_id'=>2,'config_language_id'=>3][$key] ?? null; }
};
$registry = new class($db,$config) {
    private $items;
    public function __construct($db,$config){$this->items=compact('db','config');}
    public function get($key){return $this->items[$key]??null;}
};
function expectGroup($condition,$message){if (!$condition) throw new RuntimeException($message);}
$variants = new ProductVariants($registry);
expectGroup(method_exists($variants,'visibleGroups'),'Missing batched group metadata');
expectGroup($variants->visibleGroups([1,2])===[] && !$db->queries,'OFF has no SQL');
$config->enabled=true;
foreach([1=>'Small',2=>'Large'] as $id=>$text) $db->rows[]=['family_id'=>7,'family_name'=>'Pump','axes'=>'9','product_id'=>$id,'attribute_id'=>9,'name'=>'Size','text'=>$text];
$groups=$variants->visibleGroups([1,2]);
expectGroup(count($db->queries)===1,'One query for requested batch');
expectGroup(str_contains($db->queries[0],'ps.store_id=2') && str_contains($db->queries[0],'pd.language_id=3') && str_contains($db->queries[0],'p.status=1'),'Only visible localized members');
expectGroup($groups[1]['id']==='cc-2-7' && $groups[2]['id']===$groups[1]['id'],'Stable shared ID');
expectGroup($groups[1]['options']===[['name'=>'Size','value'=>'Small']] && $groups[2]['options']===[['name'=>'Size','value'=>'Large']],'Actual distinct options');
expectGroup($groups[1]['labels']===[1=>'Size: Small',2=>'Size: Large'],'Preserve labels');
expectGroup($groups[1]['merchant_valid'] && $groups[2]['merchant_valid'],'All member metadata valid');
$db->rows[1]['text']="Large\x0BBlue";
$bad=$variants->visibleGroups([1]);
expectGroup(isset($bad[1]['labels']) && !$bad[1]['merchant_valid'],'Unsafe other member prevents incomplete Merchant group, preserves labels');
$db->rows[1]['text']='small';
expectGroup($variants->visibleGroups([1,2])===[],'Duplicate values suppressed');
echo "PASS batched variant groups\n";
