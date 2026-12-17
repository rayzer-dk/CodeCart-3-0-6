<?php
declare(strict_types=1);
namespace CodeCart\Core {
    class RelationLayer { public static $seen=[]; public function __construct($r) {} public function generateProduct(int $id): array { self::$seen[]=$id; return []; } }
}
namespace {
    define('DB_PREFIX','oc_'); define('DB_DATABASE','relation_batch_test');
    $root=dirname(__DIR__);
    require $root.'/upload/system/library/codecart/src/Queue.php';
    class Controller { public $config,$db,$registry; public function __construct($r){$this->registry=$r;$this->config=$r->get('config');$this->db=$r->get('db');} }
    require $root.'/upload/catalog/controller/cron/relation.php';
    class Rows {public $rows,$row,$num_rows; function __construct($rows=[]){$this->rows=$rows;$this->row=$rows[0]??[];$this->num_rows=count($rows);} }
    class Config {public $size=100; function get($k){return $k==='codecart_relation_status'?1:($k==='codecart_relation_batch_size'?$this->size:null);} }
    class Db {
        public $products=[],$queries=[],$state='done';
        function escape($s){return addslashes((string)$s);}
        function countAffected(){return 0;}
        function getLastId(){return 1;}
        function query($sql){
            $this->queries[]=$sql;
            if (preg_match("/product_id > '(\d+)'.* LIMIT (\d+)$/",$sql,$m)) {
                return new Rows(array_map(static fn($id)=>['product_id'=>$id],array_slice(array_values(array_filter($this->products,static fn($id)=>$id>(int)$m[1])),0,(int)$m[2])));
            }
            if (strpos($sql,'SELECT status FROM')===0) return new Rows($this->state==='missing'?[]:[['status'=>$this->state]]);
            return new Rows();
        }
    }
    class Registry {public $db,$config; function __construct(){ $this->db=new Db(); $this->config=new Config(); } function get($k){return $this->$k??null;} }
    function check($ok,$msg){if(!$ok)throw new \RuntimeException($msg);}
    $r=new Registry();$r->db->products=range(1,100);$c=new ControllerCronRelation($r);
    $c->batch(['after_id'=>0,'limit'=>50]);
    check(count(\CodeCart\Core\RelationLayer::$seen)===100,'Configured batch size not used');
    check(!array_filter($r->db->queries,static fn($sql)=>strpos($sql,'INSERT INTO')===0),'Empty continuation after exact final batch');
    $r->db->products=range(1,101);$r->db->queries=[];\CodeCart\Core\RelationLayer::$seen=[];
    $c->batch([]);
    check(count(\CodeCart\Core\RelationLayer::$seen)===100,'Incorrect full batch');
    check(count(array_filter($r->db->queries,static fn($sql)=>strpos($sql,'INSERT INTO')===0&&strpos($sql,'after_id')!==false))===1,'Missing continuation');
    $q=new \CodeCart\Core\Queue($r);
    foreach(['done','processing','pending','missing','failed'] as $state){$r->db->state=$state;$x=$q->runOne(1);check($x['status']==='skipped'&&$x['job_state']===$state&&$x['processed']===0,'Incorrect stale job state');}
    echo "PASS: configurable relation batch, no empty continuation, stale queue state\n";
}
