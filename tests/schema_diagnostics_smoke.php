<?php
declare(strict_types=1);
define('DB_PREFIX','qa_');
require dirname(__DIR__).'/upload/system/library/codecart/src/CatalogQueryDiagnostics.php';
$db=new class {
    public array $queries=array();
    public function query($sql){$this->queries[]=$sql;return (object)array('rows'=>array(array('table'=>'test','key'=>'idx','rows'=>10,'secret'=>'never exposed')));}
};
$config=new class {public function get($k){return 1;}};
$registry=new class($db,$config) {
    private $db;private $config;
    public function __construct($db,$config){$this->db=$db;$this->config=$config;}
    public function get($k){return $k==='db'?$this->db:$this->config;}
};
$plans=(new \CodeCart\Core\CatalogQueryDiagnostics($registry))->inspect(-1,4);
if(count($plans)!==6 || count($db->queries)!==6) {throw new RuntimeException('Unexpected number of queries');}
foreach($db->queries as $sql){if(strpos($sql,'EXPLAIN SELECT ')!==0 || strpos($sql,';')!==false){throw new RuntimeException('Only fixed EXPLAIN SELECT statements allowed');}}
foreach($plans as $plan){if(isset($plan['rows'][0]['secret'])){throw new RuntimeException('Unexpected fields exposed');}}
echo "Catalog EXPLAIN smoke: PASS\n";
