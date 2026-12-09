<?php
require __DIR__.'/../upload/system/library/codecart/src/OrderReadState.php';
use CodeCart\Core\OrderReadState as O;
define('DB_PREFIX','oc_');
class FakeDB {
 public bool $exists=false; public bool $denied=false; public int $baseline=10; public array $seen=[]; public int $create=0;
 function escape($v){return $v;}
 function query($sql){
  if(str_contains($sql,'INFORMATION_SCHEMA'))return (object)['num_rows'=>(int)$this->exists];
  if(str_starts_with($sql,'CREATE TABLE')){if($this->denied)throw new RuntimeException('denied');$this->exists=true;$this->create++;return (object)[];}
  if(str_starts_with($sql,'INSERT IGNORE')){if(preg_match('/SELECT (\d+), NOW\(\), 0/',$sql,$m)&&$m[1]>$this->baseline)$this->seen[(int)$m[1]]=true;return (object)[];}
  if(str_starts_with($sql,'SELECT order_id, baseline_order_id')){return (object)['rows'=>array_merge([['order_id'=>0,'baseline_order_id'=>$this->baseline]],array_map(fn($id)=>['order_id'=>$id,'baseline_order_id'=>0],array_keys($this->seen)))];}
  throw new RuntimeException('unhandled query');
 }
}
function ck($x){if(!$x)throw new RuntimeException('highlight regression');}
$db=new FakeDB();ck(O::unreadIds($db,[10,11,12])===[11=>true,12=>true]);ck($db->create===1);O::markSeen($db,11);ck(O::unreadIds($db,[10,11,12])===[12=>true]);ck($db->create===1);$other=new FakeDB();$other->denied=true;ck(O::unreadIds($other,[11])===[]);O::markSeen($other,11);echo "PASS: highlight baseline, read marker, lazy migration, permission failure\n";
