<?php
declare(strict_types=1);
// Only a disposable, isolated CI schema is supported. Never use merchant credentials.
$host=getenv('CC_SCHEMA_TEST_HOST');
if ($host!=='127.0.0.1') { fwrite(STDERR,"Isolated schema fixture required\n"); exit(2); }
define('DB_DATABASE','cc_schema_test');
define('DB_PREFIX','qa_');
$temp=sys_get_temp_dir().'/cc-schema-test-'.bin2hex(random_bytes(6));
mkdir($temp.'/config',0700,true);
define('DIR_SYSTEM',$temp.'/');
$root=dirname(__DIR__);
foreach (array('SchemaRegistry','DatabaseModernizer','DatabaseDefaults','CatalogQueryDiagnostics') as $class) {
    require $root.'/upload/system/library/codecart/src/'.$class.'.php';
}
$pdo=new PDO('mysql:host=127.0.0.1;port=3306;dbname='.DB_DATABASE.';charset=utf8mb4','cc_test','cc_test',array(PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION));
$db=new class($pdo) {
    private $pdo;
    public function __construct($pdo){$this->pdo=$pdo;}
    public function escape($s){return substr($this->pdo->quote((string)$s),1,-1);}
    public function query($s){$st=$this->pdo->query($s);$rows=$st->columnCount()?$st->fetchAll(PDO::FETCH_ASSOC):array();return (object)array('rows'=>$rows,'row'=>$rows[0]??array(),'num_rows'=>count($rows));}
};
$config=new class {public function get($key){return array('config_customer_group_id'=>1,'config_language_id'=>1,'config_store_id'=>0)[$key]??null;}};
$registry=new class($db,$config) {
    private $db;private $config;
    public function __construct($db,$config){$this->db=$db;$this->config=$config;}
    public function get($key){return $key==='db'?$this->db:($key==='config'?$this->config:null);}
};
function checkSchema($ok,$msg){if(!$ok){throw new RuntimeException($msg);}}
function spec(array $cols,array $indexes=array()): array {
    $out=array('engine'=>'InnoDB','charset'=>'utf8mb4','collation'=>'utf8mb4_unicode_ci','columns'=>array(),'indexes'=>$indexes);
    foreach ($cols as $name=>$type) { $out['columns'][$name]=array('type'=>$type); }
    return $out;
}
function meta(PDO $pdo,string $table,string $field): array {
    $s=$pdo->prepare("SELECT COLUMN_TYPE, COLLATION_NAME, COLUMN_DEFAULT, COLUMN_COMMENT, IS_NULLABLE, EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?");
    $s->execute(array('qa_'.$table,$field));return $s->fetch(PDO::FETCH_ASSOC);
}
function hasIssue(array $diff,string $type,string $table,string $column=''): bool {
    foreach ($diff['issues'] as $row) { if ($row['type']===$type && $row['table']===$table && ($column===''||$row['column']===$column)) {return true;} }
    return false;
}
try {
    $pdo->exec("ALTER DATABASE cc_schema_test CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
    $pdo->exec("CREATE TABLE qa_product (product_id SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,name VARCHAR(20) NOT NULL DEFAULT 'Товар' COMMENT 'keep comment',price DECIMAL(7,2) NOT NULL DEFAULT 1.25,quantity INT UNSIGNED NOT NULL DEFAULT 0,status TINYINT NOT NULL DEFAULT 1,date_available DATE NOT NULL,sort_order INT NOT NULL DEFAULT 0,KEY short_name(name(4)),KEY price_qty(price,quantity),KEY redundant_price(price)) ENGINE=MyISAM DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci");
    $pdo->exec("INSERT INTO qa_product(name,price,date_available) VALUES ('Ґанок і техніка',12.34,'2020-01-01'),('Сельхозтовар',5.50,'2020-01-01')");
    $pdo->exec("CREATE TABLE qa_mixed (id INT PRIMARY KEY,name VARCHAR(30) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("INSERT INTO qa_mixed VALUES(1,'Їжак')");
    $pdo->exec("CREATE TABLE qa_extension (id INT PRIMARY KEY,name VARCHAR(30) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL,custom_code VARCHAR(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("INSERT INTO qa_extension VALUES(1,'Слово','Aa')");
    $pdo->exec("CREATE TABLE qa_conflict(id INT PRIMARY KEY,name VARCHAR(30) NOT NULL UNIQUE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin");
    $pdo->exec("INSERT INTO qa_conflict VALUES(1,'A'),(2,'a')");
    $pdo->exec("CREATE TABLE qa_parent(id INT PRIMARY KEY,name VARCHAR(30) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    $pdo->exec("CREATE TABLE qa_child(id INT PRIMARY KEY,parent_id INT NOT NULL,FOREIGN KEY(parent_id) REFERENCES qa_parent(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("INSERT INTO qa_parent VALUES(1,'parent')");
    $pdo->exec("INSERT INTO qa_child VALUES(1,1)");
    $pdo->exec("CREATE TABLE qa_decimal(id INT PRIMARY KEY,amount DECIMAL(10,8) NOT NULL DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("INSERT INTO qa_decimal VALUES(1,1.12345678)");
    $pdo->exec("CREATE TABLE qa_unique(id INT PRIMARY KEY,a INT,b INT,UNIQUE KEY ab(a,b)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE qa_product_to_category(product_id INT,category_id INT,PRIMARY KEY(product_id,category_id),KEY cat(category_id)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE qa_product_to_store(product_id INT,store_id INT,PRIMARY KEY(product_id,store_id)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE qa_product_description(product_id INT,language_id INT,name VARCHAR(64),PRIMARY KEY(product_id,language_id)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE qa_product_special(product_id INT,customer_group_id INT,priority INT,price DECIMAL(10,4),date_start DATE,date_end DATE,KEY pgp(product_id,customer_group_id,priority)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE qa_product_discount(product_id INT,customer_group_id INT,quantity INT,priority INT,price DECIMAL(10,4),date_start DATE,date_end DATE,KEY pgqp(product_id,customer_group_id,quantity,priority)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE qa_review(product_id INT,status INT,rating INT,KEY ps(product_id,status)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE qa_product_reward(product_id INT,customer_group_id INT,points INT,KEY pg(product_id,customer_group_id)) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO qa_product_to_category VALUES(1,1)");
    $pdo->exec("INSERT INTO qa_product_to_store VALUES(1,0)");
    $pdo->exec("INSERT INTO qa_product_description VALUES(1,1,'Товар')");
    $contract=array('version'=>'3.0.6.1','tables'=>array(
        'product'=>spec(array('product_id'=>'int(11) unsigned','name'=>'varchar(64)','price'=>'decimal(10,4)','quantity'=>'int unsigned','status'=>'tinyint','date_available'=>'date','sort_order'=>'int'),array(array('unique'=>true,'columns'=>array('product_id')),array('unique'=>false,'columns'=>array('name')),array('unique'=>false,'columns'=>array('price')))),
        'mixed'=>spec(array('id'=>'int','name'=>'varchar(30)')),
        'extension'=>spec(array('id'=>'int','name'=>'varchar(30)')),
        'conflict'=>spec(array('id'=>'int','name'=>'varchar(30)')),
        'parent'=>spec(array('id'=>'int','name'=>'varchar(30)')),
        'child'=>spec(array('id'=>'int','parent_id'=>'int')),
        'decimal'=>spec(array('id'=>'int','amount'=>'decimal(9,4)')),
        'unique'=>spec(array('id'=>'int','a'=>'int','b'=>'int'),array(array('unique'=>true,'columns'=>array('a'))))
    ));
    file_put_contents(DIR_SYSTEM.'config/codecart_schema.json',json_encode($contract));
    $schema=new \CodeCart\Core\SchemaRegistry($registry);
    $before=$schema->diff(1000);
    $short=$schema->diff(1);
    checkSchema($short['truncated'] && $short['summary']===$before['summary'],'Complete summary despite display cap');
    checkSchema(hasIssue($before,'column_collation','mixed','name'),'Detect a legacy column under modern table default');
    checkSchema(hasIssue($before,'missing_index','product','name'),'Prefix index cannot satisfy full index');
    checkSchema(!hasIssue($before,'missing_index','product','price'),'Composite index covers left prefix');
    checkSchema(hasIssue($before,'redundant_index','product','price'),'Redundant key advisory');
    checkSchema(hasIssue($before,'missing_index','unique','a'),'Composite unique does not imply unique prefix');
    checkSchema(hasIssue($before,'type','decimal','amount'),'Decimal integer range mismatch');
    $mode=$pdo->query("SELECT @@SESSION.sql_mode")->fetchColumn();
    $timeout=$pdo->query("SELECT @@SESSION.lock_wait_timeout")->fetchColumn();
    $result=$schema->repairSafe(1000);
    checkSchema($result['fixed']>=5,'Expected repairs: '.json_encode($result,JSON_UNESCAPED_UNICODE));
    // The sensitive collation must now be blocked BEFORE attempting unsafe DDL.
    // The separate database_modernizer_collation_integration fixture still
    // reproduces MySQL 1062 on a disposable copy.
    checkSchema($result['errors']===0,'Safe repairs must not attempt conflicting DDL: '.json_encode($result,JSON_UNESCAPED_UNICODE));
    checkSchema($result['skipped']>=1 && count(array_filter($result['messages'],static function($message) {
        return str_starts_with($message,'conflict: ') && str_contains($message,'collation-preserving migration');
    }))===1,'Sensitive unique collation must have an explicit preflight blocker');
    checkSchema((int)$pdo->query("SELECT COUNT(*) FROM qa_conflict")->fetchColumn()===2 && meta($pdo,'conflict','name')['COLLATION_NAME']==='utf8mb4_bin','Sensitive comparison and both values preserved before any further repair');
    checkSchema($pdo->query("SELECT @@SESSION.sql_mode")->fetchColumn()===$mode && (string)$pdo->query("SELECT @@SESSION.lock_wait_timeout")->fetchColumn()===(string)$timeout,'Restore session settings');
    $after=$schema->diff(1000);
    checkSchema(!hasIssue($after,'engine','product') && !hasIssue($after,'charset','product') && !hasIssue($after,'column_collation','mixed','name'),'Engine and charset normalized');
    checkSchema(!hasIssue($after,'type','product') && !hasIssue($after,'missing_index','product','name'),'Safe types and full index repaired');
    $name=meta($pdo,'product','name');
    checkSchema($name['COLUMN_COMMENT']==='keep comment' && $name['IS_NULLABLE']==='NO','Column metadata preserved');
    checkSchema($name['COLLATION_NAME']==='utf8mb4_unicode_ci','Name collation preserved after widening');
    checkSchema((string)$pdo->query("SELECT name FROM qa_product WHERE product_id=1")->fetchColumn()==='Ґанок і техніка','Original Cyrillic survives conversion');
    checkSchema((string)$pdo->query("SELECT price FROM qa_product WHERE product_id=1")->fetchColumn()==='12.3400','Decimal value preserved');
    $pdo->exec("INSERT INTO qa_product(date_available) VALUES('2020-01-01')");
    checkSchema($pdo->query("SELECT name FROM qa_product ORDER BY product_id DESC LIMIT 1")->fetchColumn()==='Товар','Original column default preserved');
    checkSchema(strpos((string)meta($pdo,'product','product_id')['EXTRA'],'auto_increment')!==false,'Auto increment preserved');
    checkSchema(meta($pdo,'extension','custom_code')['COLLATION_NAME']==='ascii_bin' && hasIssue($after,'column_collation','extension','name'),'Custom column protected');
    checkSchema((int)$pdo->query("SELECT COUNT(*) FROM qa_conflict")->fetchColumn()===2 && meta($pdo,'conflict','name')['COLLATION_NAME']==='utf8mb4_bin','Conflicting values protected');
    checkSchema((int)$pdo->query("SELECT COUNT(*) FROM qa_child")->fetchColumn()===1 && hasIssue($after,'charset','parent'),'Foreign-key table protected');
    checkSchema((string)$pdo->query("SELECT amount FROM qa_decimal")->fetchColumn()==='1.12345678','Unsafe numeric narrowing refused');
    $indexes=$pdo->query("SHOW INDEX FROM qa_product")->fetchAll(PDO::FETCH_ASSOC);
    checkSchema(count(array_filter($indexes,static function($row){return $row['Key_name']==='redundant_price';}))===1,'Advisory index never removed');
    $second=$schema->repairSafe(1000);
    checkSchema($second['fixed']===0,'Successful repairs are idempotent');
    $plans=(new \CodeCart\Core\CatalogQueryDiagnostics($registry))->inspect(1,1);
    checkSchema(count($plans)===6,'Six bounded catalog plans');
    foreach ($plans as $plan) { checkSchema($plan['error']==='' && $plan['rows']!==array(),'EXPLAIN '.$plan['name'].': '.$plan['error']); }
    echo "Schema repair integration: PASS\n";
} finally {
    @unlink(DIR_SYSTEM.'config/codecart_schema.json');
    @rmdir(DIR_SYSTEM.'config'); @rmdir($temp);
}
