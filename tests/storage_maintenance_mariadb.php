<?php
declare(strict_types=1);
// Disposable QA database only. Never use production credentials.
$host=getenv('CC_MAINT_TEST_HOST');
if (!$host) { fwrite(STDERR,"Test database host required\n"); exit(2); }
define('DB_PREFIX','qa_');
$dir=sys_get_temp_dir().'/cc-maint-db-'.bin2hex(random_bytes(8));
mkdir($dir,0700); define('DIR_LOGS',$dir.'/'); define('DIR_CACHE',$dir.'/');
foreach (array('StorageMaintenance','Scheduler','SystemNotification') as $name) { require dirname(__DIR__).'/upload/system/library/codecart/src/'.$name.'.php'; }
$pdo=new PDO('mysql:host='.$host.';port=3306;dbname=cc_maintenance_test;charset=utf8mb4','cc_test','cc_test',array(PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION));
$db=new class($pdo) {
    private $pdo; private int $affected=0;
    public function __construct($pdo){$this->pdo=$pdo;}
    public function escape($s){return substr($this->pdo->quote((string)$s),1,-1);}
    public function query($s){$st=$this->pdo->query($s);$this->affected=$st->rowCount();$rows=$st->columnCount()?$st->fetchAll(PDO::FETCH_ASSOC):array();return (object)array('rows'=>$rows,'row'=>$rows[0]??array(),'num_rows'=>count($rows));}
    public function countAffected(){return $this->affected;}
    public function beginTransaction(){return $this->pdo->beginTransaction();}
    public function commit(){return $this->pdo->commit();}
    public function rollback(){return $this->pdo->rollBack();}
};
$config=new class {public function get($k){return null;}};
$registry=new class($db,$config) {
    private $db; private $config;
    public function __construct($db,$config){$this->db=$db;$this->config=$config;}
    public function get($key){return $key==='db'?$this->db:($key==='config'?$this->config:null);}
};
function qaAssert($ok,$why){if(!$ok){throw new RuntimeException($why);}}
function qaCount($pdo,$table,$where='1'){return (int)$pdo->query("SELECT COUNT(*) FROM qa_".$table." WHERE ".$where)->fetchColumn();}
try {
    foreach (array('customer_activity','customer_search','codecart_mail_audit','codecart_security_audit','customer_online','codecart_admin_login_attempt') as $table) {
        $pdo->exec("CREATE TABLE qa_".$table." (id INT AUTO_INCREMENT PRIMARY KEY,date_added DATETIME NOT NULL,INDEX(date_added)) ENGINE=InnoDB");
        $pdo->exec("INSERT INTO qa_".$table." (date_added) VALUES (DATE_SUB(NOW(),INTERVAL 100 DAY)),(NOW())");
    }
    $pdo->exec("CREATE TABLE qa_session (session_id VARCHAR(64) PRIMARY KEY,expire DATETIME,INDEX(expire)) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO qa_session VALUES ('expired',DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY)),('active',DATE_ADD(UTC_TIMESTAMP(),INTERVAL 1 DAY))");
    foreach (array('codecart_user_authorize','codecart_customer_authorize','codecart_idempotency') as $table) {
        $pdo->exec("CREATE TABLE qa_".$table." (id INT PRIMARY KEY,status VARCHAR(16),date_expire DATETIME,INDEX(date_expire)) ENGINE=InnoDB");
        $pdo->exec("INSERT INTO qa_".$table." VALUES (1,'trusted',DATE_SUB(NOW(),INTERVAL 1 DAY)),(2,'trusted',DATE_ADD(NOW(),INTERVAL 1 DAY))");
    }
    $pdo->exec("CREATE TABLE qa_codecart_search_query (id INT PRIMARY KEY,day DATE,INDEX(day)) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO qa_codecart_search_query VALUES(1,DATE_SUB(CURDATE(),INTERVAL 91 DAY)),(2,DATE_SUB(CURDATE(),INTERVAL 89 DAY))");
    $pdo->exec("CREATE TABLE qa_codecart_scheduler_history (history_id INT AUTO_INCREMENT PRIMARY KEY,task_code VARCHAR(128),message VARCHAR(255),result VARCHAR(16),source VARCHAR(16),date_added DATETIME,INDEX(date_added)) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO qa_codecart_scheduler_history(task_code,message,result,source,date_added) VALUES ('custom','done','success','web',DATE_SUB(NOW(),INTERVAL 15 DAY)),('custom','err','error','web',DATE_SUB(NOW(),INTERVAL 89 DAY)),('custom','err','error','web',DATE_SUB(NOW(),INTERVAL 91 DAY)),('custom','done','success','manual',NOW()),('core.queue.worker','status=ok, processed=0, failed=0','success','web',NOW())");
    $pdo->exec("CREATE TABLE qa_codecart_queue (queue_id INT PRIMARY KEY,status VARCHAR(16),date_modified DATETIME,INDEX(status,date_modified)) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO qa_codecart_queue VALUES (1,'failed',DATE_SUB(NOW(),INTERVAL 31 DAY)),(2,'failed',DATE_SUB(NOW(),INTERVAL 29 DAY)),(3,'processing',DATE_SUB(NOW(),INTERVAL 100 DAY)),(4,'pending',DATE_SUB(NOW(),INTERVAL 100 DAY)),(5,'done',DATE_SUB(NOW(),INTERVAL 2 DAY))");
    $pdo->exec("CREATE TABLE qa_codecart_notification (notification_id INT AUTO_INCREMENT PRIMARY KEY,code VARCHAR(160) UNIQUE,status VARCHAR(16),severity VARCHAR(16) DEFAULT 'error',title VARCHAR(190) DEFAULT 'test',message TEXT,route VARCHAR(255) DEFAULT '',date_added DATETIME DEFAULT CURRENT_TIMESTAMP,date_modified DATETIME,INDEX(date_modified)) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO qa_codecart_notification(code,status,message,date_modified) VALUES ('old-closed','resolved','x',DATE_SUB(NOW(),INTERVAL 63 DAY)),('new-closed','resolved','x',DATE_SUB(NOW(),INTERVAL 61 DAY)),('active','unread','x',DATE_SUB(NOW(),INTERVAL 100 DAY)),('hidden','dismissed','x',DATE_SUB(NOW(),INTERVAL 100 DAY)),('queue.1','unread','x',DATE_SUB(NOW(),INTERVAL 31 DAY)),('duplicate','read','x',DATE_SUB(NOW(),INTERVAL 2 DAY))");
    $pdo->exec("CREATE TABLE qa_order (id INT PRIMARY KEY) ENGINE=InnoDB"); $pdo->exec("INSERT INTO qa_order VALUES (1)");
    $service=new \CodeCart\Core\StorageMaintenance($registry);
    $preview=$service->preview(); qaAssert(count($preview)>=10,'Metadata preview');
    $result=$service->run(); qaAssert($result['success'],'Maintenance succeeds: '.json_encode($result));
    qaAssert(qaCount($pdo,'order')===1,'Order protected');
    qaAssert(qaCount($pdo,'session',"session_id='active'")===1 && qaCount($pdo,'session')===1,'Only expired session removed');
    qaAssert(qaCount($pdo,'codecart_queue')===3 && qaCount($pdo,'codecart_queue',"status='processing'")===1 && qaCount($pdo,'codecart_queue',"status='pending'")===1,'Active queue retained');
    qaAssert(qaCount($pdo,'codecart_notification',"code='queue.1' AND status='archived'")===1,'Expired failure notice archived');
    qaAssert(qaCount($pdo,'codecart_notification',"code IN ('new-closed','active','hidden')")===3 && qaCount($pdo,'codecart_notification',"code='old-closed'")===0,'62-day closed notice policy');
    qaAssert(qaCount($pdo,'codecart_scheduler_history')===2 && qaCount($pdo,'codecart_scheduler_history',"result='error'")===1,'Separate Cron history periods and no-work suppression');
    qaAssert(qaCount($pdo,'customer_activity')===1 && qaCount($pdo,'codecart_search_query')===1 && qaCount($pdo,'codecart_mail_audit')===1,'Technical retention');
    qaAssert(qaCount($pdo,'codecart_user_authorize',"id=2")===1 && qaCount($pdo,'codecart_user_authorize')===1,'Expired trusted devices only');
    $before=$pdo->query("SELECT date_modified FROM qa_codecart_notification WHERE code='duplicate'")->fetchColumn();
    $notifications=new \CodeCart\Core\SystemNotification($registry);
    $notifications->notify('duplicate','error','test','x','');
    qaAssert($pdo->query("SELECT date_modified FROM qa_codecart_notification WHERE code='duplicate'")->fetchColumn()===$before,'Unchanged notice not rewritten');
    qaAssert($service->run()['deleted']===0,'Repeated maintenance is idempotent');
    echo "MariaDB storage maintenance integration: OK\n";
} finally { foreach (glob($dir.'/*')?:array() as $file) { @unlink($file); } @rmdir($dir); }
