<?php
require_once dirname(__DIR__) . '/upload/system/library/codecart/src/Scheduler.php';
require_once dirname(__DIR__) . '/upload/system/library/codecart/src/StorageMaintenance.php';
use CodeCart\Core\Scheduler;

function checkHistory(bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
}
$cases = array(
    'core.mail.campaign'=>'Mail campaigns: sent 0, failed 0, suppressed 0',
    'core.cart.reminder'=>'Cart reminders: sent 0, errors 0, skipped 0',
    'core.stock.notify'=>'Stock notifications: sent 0, failed 0',
    'core.queue.worker'=>'status=ok, processed=0, failed=0',
    'core.security.cleanup'=>'Maintenance: removed 0, errors 0'
);
foreach ($cases as $code=>$message) {
    foreach (array('cli','web','visitor') as $source) {
        checkHistory(Scheduler::isRoutineEmptySuccess($code,$source,true,$message), 'Empty automatic run must be omitted');
    }
    checkHistory(!Scheduler::isRoutineEmptySuccess($code,'manual',true,$message), 'Manual run must be recorded');
    checkHistory(!Scheduler::isRoutineEmptySuccess($code,'web',false,$message), 'Error must be recorded');
    checkHistory(!Scheduler::isRoutineEmptySuccess($code,'web',true,$message . ' changed'), 'Other outcome must be recorded');
}
checkHistory(!Scheduler::isRoutineEmptySuccess('custom.task','web',true,$cases['core.queue.worker']), 'Custom task must be recorded');
define('DB_PREFIX','test_');
$db = new class {
    public array $queries = array();
    public function escape($s) { return addslashes($s); }
    public function query($sql) { $this->queries[] = $sql; }
    public function countAffected() { return count($this->queries) < 2 ? 500 : 5; }
};
$registry = new class($db) {
    private $db;
    public function __construct($db) { $this->db = $db; }
    public function get($key) { return $key === 'db' ? $this->db : null; }
};
$scheduler = new Scheduler($registry);
checkHistory($scheduler->pruneHistory() === 505 && count($db->queries) === 2, 'Bounded history cleanup');
foreach ($db->queries as $sql) {
    checkHistory(strpos($sql,"result='success' AND source IN ('cli','web','visitor')") !== false, 'Keep recent manual and errors');
    checkHistory(strpos($sql,'INTERVAL 14 DAY') !== false && strpos($sql,'INTERVAL 90 DAY') !== false && strpos($sql,'LIMIT 500') !== false, 'Retention and batch size');
}
echo "Scheduler history retention checks passed.\n";
