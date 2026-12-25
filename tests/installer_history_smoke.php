<?php
// Metadata-only operations and actual history SQL executed on an isolated SQLite fixture.
// LOCATE models MySQL's literal substring behavior; live MariaDB is not required by this test.
$root=sys_get_temp_dir().'/cc-history-test-'.bin2hex(random_bytes(5));
foreach (['admin','catalog','system','image','storage','upload'] as $dir) mkdir($root.'/'.$dir,0700,true);
define('DIR_APPLICATION',$root.'/admin/');define('DIR_CATALOG',$root.'/catalog/');define('DIR_SYSTEM',$root.'/system/');define('DIR_IMAGE',$root.'/image/');define('DIR_STORAGE',$root.'/storage/');define('DIR_UPLOAD',$root.'/upload/');define('DB_PREFIX','oc_');
class Model {public $db;}
class Controller {public $load,$request,$response,$user,$db,$config,$log,$language,$model_setting_extension,$model_setting_setting,$session,$url;}
require dirname(__DIR__).'/upload/system/library/codecart/src/InstallerHistory.php';
require dirname(__DIR__).'/upload/system/library/codecart/src/ExtensionInstallJournal.php';
require dirname(__DIR__).'/upload/admin/model/setting/extension.php';
require dirname(__DIR__).'/upload/admin/controller/marketplace/install.php';
require dirname(__DIR__).'/upload/admin/controller/marketplace/installer.php';
require dirname(__DIR__).'/upload/system/library/pagination.php';
use CodeCart\Core\InstallerHistory as H;
use CodeCart\Core\ExtensionInstallJournal as J;
class DBFixture {
 public PDO $pdo; public bool $truncateGroups=false;
 function __construct(){
  $this->pdo=new PDO('sqlite::memory:');
  $this->pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
  $this->pdo->sqliteCreateFunction('LOCATE',function($needle,$value){$pos=mb_stripos((string)$value,$needle,0,'UTF-8');return $pos===false?0:$pos+1;},2);
  $this->pdo->exec('CREATE TABLE oc_extension_install(extension_install_id INTEGER PRIMARY KEY,filename TEXT,date_added TEXT); CREATE TABLE oc_extension_path(extension_path_id INTEGER PRIMARY KEY,extension_install_id INTEGER,path TEXT); CREATE TABLE oc_modification(extension_install_id INTEGER,name TEXT,code TEXT,status INTEGER,version TEXT);');
 }
 function escape($s){return str_replace("'","''",$s);}
 function query($sql){if(preg_match('/^SELECT/i',$sql)){ $rows=$this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);if($this->truncateGroups && str_contains($sql,'GROUP_CONCAT(DISTINCT')){foreach($rows as &$row){$row['visible_ids']=substr((string)$row['visible_ids'],0,1);}unset($row);}return (object)['rows'=>$rows,'row'=>$rows[0]??[],'num_rows'=>count($rows)]; }$this->pdo->exec($sql);return (object)['rows'=>[],'row'=>[],'num_rows'=>0];}
}
$db=new DBFixture;
$db->pdo->beginTransaction();$insert=$db->pdo->prepare('INSERT INTO oc_extension_install VALUES(?,?,?)');
for($id=1;$id<=1665;$id++){
 $filename=match($id){104=>'Translate_Expert_4.1.0.ocmod.zip',526=>'Translate_Expert_5.6.3.ocmod.zip',611=>'Translate_Expert_5.9.4.ocmod.zip',635=>'Translate_Expert_6.0.2.ocmod.zip',44=>'Old_empty.ocmod.zip',45=>'literal_%_file.ocmod.zip',99=>"O'Reilly.ocmod.zip",default=>'Package_'.$id.'.ocmod.zip'};
 $insert->execute([$id,$filename,'2020-01-01 10:00:00']);
}
$db->pdo->commit();
$db->pdo->exec("INSERT INTO oc_extension_path VALUES (1,104,'admin/view/stylesheet/pro_translate_expert.css'),(2,104,'exclusive-legacy.php'),(3,526,'admin/view/stylesheet/pro_translate_expert.css'),(4,526,'legacy-526.php'),(5,635,'admin/view/stylesheet/pro_translate_expert.css'),(6,611,'license_client_pro.php'),(7,635,'license_client_pro.php'),(8,45,'one.php'); INSERT INTO oc_modification(extension_install_id,name,code,status) VALUES(104,'Translate Expert old','translate_old',0),(635,'Translate Expert current','translate_current',1),(105,'Disabled only','disabled',0),(601,'Current XML','current_xml',1);");
$model=new ModelSettingExtension;$model->db=$db;
$check=0;function check($ok,$msg){global $check;if(!$ok)throw new RuntimeException('FAIL '.$msg);$check++;echo "PASS $msg\n";}
$c=new ControllerMarketplaceInstall;$c->db=$db;$c->model_setting_extension=$model;
$c->model_setting_setting=new class {public array $data=[];function getSetting($code,$storeId){return $this->data;}function editSetting($code,$data,$storeId){$this->data=$data;}};
$c->load=new class{function language($s){}function model($s){}};$c->language=new class{function get($key){return $key;}};$c->config=new class{function get($key){return false;}};$c->log=new class{function write($s){}};
$c->user=new class{public bool $allow=true;function hasPermission($a,$b){return $this->allow;}};
$c->request=(object)['post'=>[],'server'=>['REQUEST_METHOD'=>'POST']];
$c->response=new class{public array $out=[];function addHeader($s){}function setOutput($s){$this->out=json_decode($s,true);}};
function change($id,$op){global $c;$c->request->post=['extension_install_id'=>$id,'operation'=>$op];$c->historyRecord();return $c->response->out;}
function archived(){global $c;return $c->model_setting_setting->data[H::SETTING_KEY]??[];}
try {
 check($model->getTotalExtensionInstalls()===1665 && $model->getExtensionInstalls(0,10)[0]['extension_install_id']===1665,'all records, newest first with ID tie-break');
 check($model->getExtensionInstalls(1660,10)[0]['extension_install_id']===5,'stable pagination over 167 pages');
 check($model->getTotalExtensionInstalls('translate_expert')===4 && array_column($model->getExtensionInstalls(0,10,'translate_expert'),'extension_install_id')===[635,611,526,104],'search reaches old versions across history, case insensitive');
 check($model->getTotalExtensionInstalls('literal_%')===1 && $model->getTotalExtensionInstalls("O'Reilly")===1,'literal wildcard and apostrophe matching');
 check($model->getTotalExtensionInstalls('translate_current')===1 && $model->getTotalExtensionInstalls('Translate Expert current')===1,'search by current modification code and name');
 check(H::filter('test&amp;more')==='test&more' && H::filter(['array'])==='' && mb_strlen(H::filter(str_repeat('я',300)))===255,'bounded normalized input');
 $state=$model->getExtensionInstallHistoryInfo([104,526,635,44,105]);
 check($state[104]['paths']===2&&$state[104]['shared_newer']&&$state[104]['modifications']===1&&$state[104]['enabled']===0,'disabled historical OCMOD, partial shared path proof');
 check($state[635]['enabled']===1&&!$state[635]['shared_newer'],'current enabled modification distinguished');
 $live=$root.'/admin/live-logo.php';file_put_contents($live,'never changed');$snapshot=$db->pdo->query('SELECT * FROM oc_extension_path ORDER BY extension_path_id')->fetchAll(PDO::FETCH_ASSOC);
 check(isset(change(104,'archive')['success'])&&in_array(104,archived(),true),'archive disabled previous version with exclusive old paths');
 check(isset(change(526,'archive')['success'])&&in_array(526,archived(),true),'archive legacy shared earlier version without journal');
 check(file_get_contents($live)==='never changed' && $db->pdo->query('SELECT * FROM oc_extension_path ORDER BY extension_path_id')->fetchAll(PDO::FETCH_ASSOC)===$snapshot,'archive preserves all files and ownership records');
 check($model->getTotalExtensionInstalls('translate_expert',archived())===2&&$model->getTotalExtensionInstalls('translate_expert',archived(),true)===4,'archived search and pagination filters share totals');
 check(isset(change(635,'archive')['error']) && isset(change(105,'archive')['error']),'current active and disabled unsuperseded version cannot be archived');
 $db->pdo->exec('UPDATE oc_modification SET status=1 WHERE extension_install_id=104');
 check($model->getTotalExtensionInstalls('translate_expert',archived())===3,'reactivated archived OCMOD appears automatically');
 $db->pdo->exec('UPDATE oc_modification SET status=0 WHERE extension_install_id=104');
 check(isset(change(104,'remove')['error']) && isset(change(526,'remove')['error']),'record deletion never drops file or disabled modification ownership');
 check(isset(change(104,'restore')['success'])&&!in_array(104,archived(),true),'restore visibility without uninstall');
 $journal=new J;$journal->prepare(600,'old.xml.zip',[]);$journal->complete(600);$journal->prepare(601,'new.xml.zip',[]);$journal->backupModification(601,['extension_install_id'=>600,'code'=>'current_xml','name'=>'previous']);$journal->complete(601);
 check(isset(change(600,'archive')['success'])&&isset(change(600,'remove')['error'])&&$journal->getPreviousModification(601)['extension_install_id']===600,'XML successor rollback chain retained; archive only');
 check(isset(change(44,'remove')['success']) && !$model->getExistingExtensionInstallIds([44]),'delete only independent empty legacy record');
 check(isset(change(45,'remove')['error'])&&$model->getExistingExtensionInstallIds([45])===[45],'file-only independent record cannot be removed');
 file_put_contents(DIR_UPLOAD.'pending.tmp','pending');check(isset(change(46,'remove')['error']),'pending installer upload blocks empty record cleanup');unlink(DIR_UPLOAD.'pending.tmp');
 $c->request->server['REQUEST_METHOD']='GET';check(change(46,'remove')['error']==='error_permission','metadata mutation requires POST');
 $c->request->server['REQUEST_METHOD']='POST';$c->user->allow=false;check(change(46,'remove')['error']==='error_permission','modify permission required');
 $c->user->allow=true;check(isset(change(46,'remove')['success']),'safe empty removal succeeds after permission and upload restored');
 $listing=new ControllerMarketplaceInstaller;$listing->model_setting_extension=$model;$listing->model_setting_setting=$c->model_setting_setting;
 $listing->load=new class{function language($s){}function model($s){}function view($route,$data){return $data;}};
 $listing->language=new class{function get($key){return $key==='date_format_short'?'Y-m-d':($key==='text_pagination'?'%d-%d of %d (%d pages)':$key);}};
 $listing->response=new class{public array $out=[];function addHeader($s){}function setOutput($data){$this->out=$data;}};
 $listing->session=(object)['data'=>['user_token'=>'test-fixture']];
 $listing->url=new class{function link($route,$query,$secure){return 'index.php?route='.$route.'&'.$query;}};
 $listing->request=(object)['get'=>['filter_filename'=>'translate_expert','page'=>166,'include_archived'=>'0']];
 $listing->history();$view=$listing->response->out;
 check($view['page']===1&&array_column($view['histories'],'extension_install_id')===[635,611,104]&&$view['results']==='1-3 of 3 (1 pages)','controller clamps filtered pagination and excludes archived rows');
 check($view['histories'][0]['status']==='text_history_ocmod_enabled'&&!$view['histories'][0]['can_archive']&&$view['histories'][2]['can_archive'],'controller distinguishes active versus disabled shared legacy rows');
 $listing->request->get=['filter_filename'=>'translate_expert','include_archived'=>'1'];$listing->history();$view=$listing->response->out;
 check(array_column($view['histories'],'extension_install_id')===[635,611,526,104]&&$view['histories'][2]['archived']&&!$view['histories'][2]['can_uninstall'],'archived view retains old record and offers restore only');
 $listing->request->get=['filter_filename'=>'Package','include_archived'=>'1','page'=>'2'];$listing->history();$view=$listing->response->out;
 check($view['page']===2&&str_contains($view['pagination'],'filter_filename=Package&include_archived=1'),'pagination preserves filter and archive scope');
 $db->pdo->exec("UPDATE oc_modification SET version='6.0.2' WHERE extension_install_id=635");
 check($model->getTotalExtensionInstalls('6.0.2')===1,'search by explicit version');
 $listing->request->get=['filter_filename'=>'tran','include_archived'=>'1','sort'=>'filename','order'=>'ASC'];
 $listing->history();$view=$listing->response->out;
 check(array_column($view['histories'],'extension_install_id')===[104,526,611,635]&&$view['sort_links']['filename']['order']==='DESC','filename sort asc and next direction');
 $listing->request->get['order']='DESC';$listing->history();$view=$listing->response->out;
 check(array_column($view['histories'],'extension_install_id')===[635,611,526,104],'filename sort desc');
 $listing->request->get['sort']='status';$listing->request->get['order']='ASC';$listing->history();$view=$listing->response->out;
 $labels=array_column($view['histories'],'status');$expected=$labels;natcasesort($expected);
 check($labels===array_values($expected),'status sorted by actual display labels');
 $listing->request->get=['sort'=>'unauthorized','order'=>'ASC','filter_filename'=>'tran','include_archived'=>'1'];$listing->history();$view=$listing->response->out;
 check($view['sort']==='date_added'&&array_column($view['histories'],'extension_install_id')===[104,526,611,635],'invalid sort defaults safely, date order works');
 $db->pdo->exec("INSERT INTO oc_extension_path VALUES (901,447,'admin/shared-client.php'),(902,448,'admin/shared-client.php')");
 $state=$model->getExtensionInstallHistoryInfo([447,448]);
 check($state[447]['shared_newer']&&!$state[447]['shared_older']&&$state[448]['shared_older']&&!$state[448]['shared_newer'],'older and later shared ownership both recognized');
 $listing->request->get=['filter_filename'=>'Package_44','include_archived'=>'0','sort'=>'date_added','order'=>'ASC'];
 $listing->history();$view=$listing->response->out;
 $byId=array_column($view['histories'],null,'extension_install_id');
 check($byId[447]['can_archive']&&!$byId[447]['can_uninstall']&&!$byId[448]['can_uninstall']&&!$byId[448]['can_archive'],'legacy shared old can archive; latest shared record cannot delete');
 check(isset(change(447,'archive')['success']),'shared legacy older record archive succeeds without file removal');
 $listing->request->get=['filter_filename'=>'Package_44','include_archived'=>'0'];$listing->history();$view=$listing->response->out;
 check($view['archived_count']===1,'count hidden archived matching search');
 $listing->request->get['include_archived']='1';$listing->history();$view=$listing->response->out;
 check($view['archived_count']===1,'same count when showing archived');
 $listing->request->get=['filter_filename'=>'nothing matches','include_archived'=>'0'];$listing->history();$view=$listing->response->out;
 check($view['archived_count']===0,'archive count follows search');
 $db->pdo->exec('UPDATE oc_modification SET status=1 WHERE extension_install_id=104');
 $listing->request->get=['filter_filename'=>'translate_expert','include_archived'=>'1'];$listing->history();$view=$listing->response->out;
 $byId=array_column($view['histories'],null,'extension_install_id');
 check($byId[104]['status']==='text_history_active_shared'&&!$byId[104]['can_archive']&&!$byId[104]['can_uninstall']&&$byId[104]['modifications_href']!=='','active shared old record clearly warns and protects files');
 $normal=$model->getExtensionInstallHistoryInfo([104,526,635,447,448]);
 $db->truncateGroups=true;$fallback=$model->getExtensionInstallHistoryInfo([104,526,635,447,448]);$db->truncateGroups=false;
 check($normal===$fallback,'truncated aggregate falls back to exact owner ranges');
 echo "$check history checks passed\n";
} finally { $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($it as $e){if($e->isDir())rmdir($e->getPathname());else unlink($e->getPathname());}rmdir($root); }
