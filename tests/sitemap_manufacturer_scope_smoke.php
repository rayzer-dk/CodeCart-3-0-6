<?php
require dirname(__DIR__).'/upload/system/engine/model.php';
require dirname(__DIR__).'/upload/system/engine/registry.php';
require dirname(__DIR__).'/upload/catalog/model/catalog/manufacturer.php';
define('DB_PREFIX','oc_');
$db=new PDO('sqlite::memory:');$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);$db->sqliteCreateFunction('NOW',fn()=> '2026-12-24 00:00:00',0);
$db->exec('CREATE TABLE oc_manufacturer(manufacturer_id INTEGER,noindex INTEGER); CREATE TABLE oc_manufacturer_to_store(manufacturer_id INTEGER,store_id INTEGER); CREATE TABLE oc_manufacturer_description(manufacturer_id INTEGER,language_id INTEGER); CREATE TABLE oc_product(product_id INTEGER,manufacturer_id INTEGER,status INTEGER,date_available TEXT,quantity INTEGER); CREATE TABLE oc_product_to_store(product_id INTEGER,store_id INTEGER); CREATE TABLE oc_product_description(product_id INTEGER,language_id INTEGER);');
for($id=1;$id<=9;$id++){
 $db->exec('INSERT INTO oc_manufacturer VALUES('.$id.','.($id===5?0:1).')');
 $db->exec('INSERT INTO oc_manufacturer_to_store VALUES('.$id.','.($id===8?2:1).')');
 $db->exec('INSERT INTO oc_manufacturer_description VALUES('.$id.','.($id===6?2:1).')');
 if($id===9)continue;
 $db->exec("INSERT INTO oc_product VALUES($id,$id,".($id===2?0:1).",'".($id===3?'2027-01-01':'2026-01-01')."',0)");
 $db->exec('INSERT INTO oc_product_to_store VALUES('.$id.','.($id===4||$id===8?2:1).')');
 $db->exec('INSERT INTO oc_product_description VALUES('.$id.','.($id===7?2:1).')');
}
$db->exec("INSERT INTO oc_product VALUES(101,1,1,'2026-01-01',6); INSERT INTO oc_product_to_store VALUES(101,1); INSERT INTO oc_product_description VALUES(101,1)");
$registry=new Registry();$adapter=new class($db){private $db;function __construct($db){$this->db=$db;}function query($sql){$rows=$this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);return(object)['rows'=>$rows,'row'=>$rows[0]??[],'num_rows'=>count($rows)];}};
$config=new class{public $v=['config_store_id'=>1,'config_language_id'=>1,'config_noindex_status'=>1];function get($key){return $this->v[$key]??null;}};
$registry->set('config',$config);$registry->set('db',$adapter);$m=new ModelCatalogManufacturer($registry);
$check=function($expected)use($m){$rows=array_map('intval',array_column($m->getManufacturersForSitemap(),'manufacturer_id'));if($rows!==$expected||$m->getTotalManufacturersForSitemap()!==count($expected))throw new RuntimeException(json_encode($rows));foreach($expected as $i=>$id){if((int)$m->getManufacturersForSitemap($i,1)[0]['manufacturer_id']!==$id)throw new RuntimeException('paging mismatch');}if($m->getManufacturersForSitemap(count($expected),1)!==[])throw new RuntimeException('paging beyond count');};
$check([1]);$config->v['config_noindex_status']=0;$check([1,5]);$config->v['config_store_id']=2;$check([8]);$config->v['config_language_id']=2;$check([]);echo "PASS manufacturer sitemap list/count, language, store, date, disabled, noindex, zero stock, duplicate products\n";
