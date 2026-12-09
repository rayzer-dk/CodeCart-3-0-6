<?php
require __DIR__ . '/../upload/system/engine/model.php';
require __DIR__ . '/../upload/system/library/codecart/blackbox_store.php';
define('DB_PREFIX','oc_');
$secret=str_repeat('x',64);
$cfg=new class($secret){function __construct(private $secret){} function get($key){return ['config_blackbox_cache_secret'=>$this->secret,'config_blackbox_status'=>1,'config_blackbox_api_key'=>'fake','config_blackbox_cache_days'=>7][$key]??null;}};
$rows=[]; $orders=[];
foreach ([['match',null,2,0,true],['clean',0,2,0,false],['match',2,2,0,false],['match',null,3,0,true],['match',null,4,0,false],['unknown',null,2,0,true],['clean',0,3,1,true]] as $i=>$v){$phone=sprintf('050000%04d',$i);$orders[]=['order_id'=>$i+1,'telephone'=>$phone];$rows[]=['phone_key'=>hash_hmac('sha256',$phone,$secret),'state'=>$v[0],'complaints'=>$v[1],'details_json'=>json_encode(['format'=>$v[2]]),'checked_at'=>'2026-12-09 12:00:00','stale'=>$v[3]];$expected[$i+1]=$v[4];}
$db=new class($rows){ public int $calls=0;function __construct(private $rows){}function query($sql){$this->calls++;return (object)['rows'=>$this->rows];}};
$reg=new class($cfg,$db){function __construct(private $cfg, private $db){}function get($key){return $key==='config'?$this->cfg:$this->db;}};
$store=new CodeCart\Integration\BlackBoxStore($reg);$r=$store->cached($orders);
foreach($expected as $id=>$v){if($r[$id]['retry_due']!==$v)throw new RuntimeException('Cache retry '.$id);}
if($db->calls!==1)throw new RuntimeException('N+1');
echo 'PASS 7 cache assertions',PHP_EOL;
