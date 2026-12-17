<?php
define('DB_PREFIX','oc_');
require dirname(__DIR__).'/upload/system/library/codecart/src/SearchIndex.php';
class AutoIndexDb {
    public $sql=[],$busy=false,$scope=[];
    public function escape($v){return addslashes($v);}
    public function query($s){
        $this->sql[]=$s;
        $rows=[];
        if (str_contains($s,'INFORMATION_SCHEMA.TABLES')) $rows=[['found'=>1]];
        elseif (str_contains($s,'SELECT DISTINCT s.store_id')) $rows=$this->scope?[$this->scope]:[];
        elseif (str_contains($s,'GET_LOCK')) $rows=[['acquired'=>$this->busy?0:1]];
        return (object)['row'=>$rows[0]??[],'rows'=>$rows,'num_rows'=>count($rows)];
    }
}
$db=new AutoIndexDb();
use CodeCart\Core\SearchIndex;
if (SearchIndex::automaticStep($db)!==['status'=>'idle']) throw new RuntimeException('Idle index rebuilt');
$db->scope=['store_id'=>2,'language_id'=>3];$db->busy=true;
if (SearchIndex::automaticStep($db)!==['status'=>'busy']) throw new RuntimeException('Concurrent index not skipped');
$db->busy=false;
try { SearchIndex::withScopeLock($db,2,3,static function(){throw new RuntimeException('fixture');}); } catch (RuntimeException $e) { if($e->getMessage()!=='fixture')throw $e; }
if (!str_contains(end($db->sql),'RELEASE_LOCK')) throw new RuntimeException('Lock not released');
if (!str_contains(implode("\n",$db->sql),"codecart_search_auto_status") || !str_contains(implode("\n",$db->sql),'st.ready=0')) throw new RuntimeException('Scope or stale guard absent');
echo "PASS automatic index scope, idle, lock conflict and release\n";
