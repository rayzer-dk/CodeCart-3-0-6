<?php
$root=sys_get_temp_dir().'/ccp-usage-'.bin2hex(random_bytes(5));
foreach (['image/catalog/demo','catalog/view','catalog/controller','catalog/model','catalog/language'] as $d) mkdir($root.'/'.$d,0700,true);
define('DIR_IMAGE',$root.'/image/');define('DIR_CATALOG',$root.'/catalog/');define('DB_PREFIX','oc_');define('HTTPS_CATALOG','https://shop.example/');
class Controller {public $db,$load,$language,$request,$response,$user,$log,$url,$config,$session;}
function utf8_strtolower($v){return strtolower($v);}
require dirname(__DIR__).'/upload/admin/controller/common/filemanager.php';
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "PASS $msg\n";}
class DBFixture {
 public array $queries=[];public bool $wide=true;public bool $direct=true;
 function escape($v){return addslashes($v);}
 function query($sql){$this->queries[]=$sql;
  if(str_contains($sql,'information_schema.COLUMNS')){
   if(str_contains($sql,'t.ENGINE'))return (object)['rows'=>$this->direct?[['TABLE_NAME'=>'oc_product','ENGINE'=>'InnoDB']]:[]];
   $rows=[];if($this->wide)for($i=0;$i<165;$i++)$rows[]=['TABLE_NAME'=>'oc_extra_'.$i,'COLUMN_NAME'=>'photo'];
   $rows[]=['TABLE_NAME'=>'oc_product_description','COLUMN_NAME'=>'description'];return (object)['rows'=>$rows];
  }
  if(str_starts_with($sql,'SELECT COUNT(*)'))return (object)['row'=>['total'=>str_contains($sql,"https://shop.example/image/catalog/demo/photo%20one.jpg")?1:0]];
  if(str_starts_with($sql,'SELECT p.record_id'))return (object)['rows'=>[['record_id'=>21,'name'=>'Fixture product']]];
  if(str_starts_with($sql,'SELECT COALESCE'))return (object)['row'=>['r0'=>str_ends_with($sql,'`oc_product_description`')?1:0]];
  throw new RuntimeException('Unexpected fixture SQL: '.$sql);
 }
}
try{
 file_put_contents(DIR_IMAGE.'catalog/demo/photo one.jpg','fixture');
 $c=new ControllerCommonFileManager();$c->db=new DBFixture();$c->user=new class{function hasPermission($a,$b){return true;}};
 $c->load=new class{function language($r){}};$c->language=new class{function get($k){return $k;}};$c->log=new class{function write($m){echo "LOG $m\n";}};
 $c->url=new class{function link($r,$q,$s){return 'https://shop.example/admin/index.php?route='.$r.'&'.$q;}};
 $c->config=new class{function get($k){return 1;}};$c->session=(object)['data'=>['user_token'=>'test']];
 $c->request=(object)['server'=>['REQUEST_METHOD'=>'POST'],'post'=>['path'=>['catalog/demo/photo one.jpg']]];
 $c->response=new class{public array $json=[];function addHeader($v){}function setOutput($v){$this->json=json_decode($v,true);}};
 $c->usage();$j=$c->response->json;
 check(!isset($j['error'])&&$j['total']===2,'direct encoded local URL and description returned');
 check($j['complete']===false,'oversize schema marked incomplete, not zero');
 check($j['groups'][1]['records'][0]['id']===21,'description record link available');
 $qs=array_filter($c->db->queries,fn($q)=>str_starts_with($q,'SELECT COALESCE'));
 check(str_ends_with(reset($qs),'`oc_product_description`')&&count($qs)===160,'known columns first, cap retained');
 $audit=(new ReflectionMethod($c,'contentReferenceAudit'))->invoke($c,['catalog/demo/photo one.jpg']);
 check(!$audit['complete']&&isset($audit['matched']['catalog/demo/photo one.jpg']),'deletion audit remains fail-closed');
 $c->db->wide=false;$c->usage();check($c->response->json['complete']===true,'normal schema reports completed scan');
} finally {foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $e){$e->isDir()?rmdir($e->getPathname()):unlink($e->getPathname());}rmdir($root);}
