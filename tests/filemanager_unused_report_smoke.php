<?php
$root=sys_get_temp_dir().'/ccp-unused-'.bin2hex(random_bytes(5));
foreach (['image/catalog/demo','catalog/view','catalog/controller','catalog/model','catalog/language'] as $d) mkdir($root.'/'.$d,0700,true);
define('DIR_IMAGE',$root.'/image/');define('DIR_CATALOG',$root.'/catalog/');define('DB_PREFIX','oc_');
class Controller {public $db,$load,$language,$request,$response,$user,$log,$url,$config,$session;}
function utf8_strtolower($v){return strtolower($v);}
require dirname(__DIR__).'/upload/admin/controller/common/filemanager.php';
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "PASS $msg\n";}
class DBFixture {
 public bool $wide=false;
 function escape($v){return addslashes($v);}
 function query($sql){
  if(str_contains($sql,'information_schema.COLUMNS')){
   if(str_contains($sql,'t.ENGINE'))return (object)['rows'=>[['TABLE_NAME'=>'oc_product','ENGINE'=>'InnoDB']]];
   $rows=[];if($this->wide)for($i=0;$i<513;$i++)$rows[]=['TABLE_NAME'=>'oc_extra_'.$i,'COLUMN_NAME'=>'photo'];
   $rows[]=['TABLE_NAME'=>'oc_product_description','COLUMN_NAME'=>'description'];return (object)['rows'=>$rows];
  }
  if(str_starts_with($sql,'SELECT DISTINCT image'))return (object)['rows'=>[['image'=>'catalog/demo/used.jpg']]];
  if(str_starts_with($sql,'SELECT COALESCE')){
    preg_match_all('/ AS (r\d+)/',$sql,$matches);$row=[];
    foreach($matches[1] as $alias)$row[$alias]=0;
    return (object)['row'=>$row];
  }
  throw new RuntimeException('Unexpected fixture SQL: '.$sql);
 }
}
try{
 foreach(['used.jpg','free.jpg'] as $name)file_put_contents(DIR_IMAGE.'catalog/demo/'.$name,'fixture');
 $c=new ControllerCommonFileManager();$c->db=new DBFixture();$c->user=new class{function hasPermission($a,$b){return true;}};
 $c->load=new class{function language($r){}};$c->language=new class{function get($k){return $k;}};$c->log=new class{function write($m){echo "LOG $m\n";}};
 $c->request=(object)['server'=>['REQUEST_METHOD'=>'POST'],'post'=>['directory'=>'demo']];
 $c->response=new class{public array $json=[];function addHeader($v){}function setOutput($v){$this->json=json_decode($v,true);}};
 $c->unusedImages();$j=$c->response->json;check(!isset($j['error'])&&$j['complete']&&$j['files']===['catalog/demo/free.jpg']&&$j['unverified']===[],'complete scan reports unused photo only');
 $c->db->wide=true;$c->unusedImages();$j=$c->response->json;check(!isset($j['error'])&&!$j['complete']&&$j['files']===[]&&$j['unverified']===['catalog/demo/free.jpg'],'incomplete scan exposes provisional unmatched photo but no deletion candidate');
 $c->request->post=['directory'=>'demo'];$c->db->wide=false;unlink(DIR_IMAGE.'catalog/demo/used.jpg');unlink(DIR_IMAGE.'catalog/demo/free.jpg');$c->unusedImages();$j=$c->response->json;check($j['complete']&&$j['scanned']===0&&$j['files']===[],'empty folder returns clean empty report');
} finally {foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $e){$e->isDir()?rmdir($e->getPathname()):unlink($e->getPathname());}rmdir($root);}
