<?php
declare(strict_types=1);
define('DB_PREFIX','qa_');
require dirname(__DIR__).'/upload/system/library/codecart/src/DatabasePerformanceSnapshot.php';
$db=new class {
    public array $queries=array();
    public function escape($s){return addslashes($s);}
    public function query($sql){
        $this->queries[]=$sql;
        if(strpos($sql,'SHOW GLOBAL VARIABLES')===0){$rows=array(array('Variable_name'=>'slow_query_log','Value'=>'OFF'),array('Variable_name'=>'secret_password','Value'=>'secret'));}
        elseif(strpos($sql,'SHOW GLOBAL STATUS')===0){$rows=array(array('Variable_name'=>'Uptime','Value'=>'100'),array('Variable_name'=>'Innodb_buffer_pool_reads','Value'=>'50'));}
        elseif(strpos($sql,'SELECT ENGINE,')===0){$rows=array(array('ENGINE'=>'InnoDB','tables_count'=>2,'data_bytes'=>'1024','index_bytes'=>'512'));}
        else{throw new RuntimeException('Unexpected SQL: '.$sql);}
        return (object)array('rows'=>$rows);
    }
};
$registry=new class($db){private $db;public function __construct($db){$this->db=$db;}public function get($key){return $this->db;}};
$out=(new \CodeCart\Core\DatabasePerformanceSnapshot($registry))->capture();
if(count($db->queries)!==3 || isset($out['variables']['secret_password']) || $out['store_tables_by_engine'][0]['tables']!==2 || $out['global_status']['Uptime']!=='100'){throw new RuntimeException('Snapshot contract failed');}
echo "Database performance snapshot smoke: PASS\n";
