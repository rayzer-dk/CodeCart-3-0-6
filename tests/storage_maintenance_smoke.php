<?php
declare(strict_types=1);
$dir=sys_get_temp_dir().'/cc-maintenance-'.bin2hex(random_bytes(8));
mkdir($dir,0700);
define('DIR_LOGS',$dir.'/');
define('DIR_CACHE',$dir.'/');
define('DB_PREFIX','qa_');
foreach (array('StorageMaintenance','ErrorLogRetention','LogInsights') as $name) {
    require dirname(__DIR__).'/upload/system/library/codecart/src/'.$name.'.php';
}
require dirname(__DIR__).'/upload/system/library/log.php';
use CodeCart\Core\StorageMaintenance as Policy;
use CodeCart\Core\ErrorLogRetention as Rotation;
use CodeCart\Core\LogInsights;
function ensureMaintenance($ok,$why) { if (!$ok) { throw new RuntimeException($why); } }
try {
    ensureMaintenance(Policy::LOG_BYTES===10485760 && Policy::LOG_ARCHIVES===3,'Log policy');
    ensureMaintenance(Policy::CRON_SUCCESS_DAYS===14 && Policy::CRON_ERROR_DAYS===90 && Policy::NOTIFICATION_DAYS===62 && Policy::FAILED_QUEUE_DAYS===30 && Policy::BACKUP_KEEP===7,'Retention policy');
    $config=new class { public function get($key){return null;} };
    $registry=new class($config) {
        private $config;
        public function __construct($config){$this->config=$config;}
        public function get($key){return $key==='config'?$this->config:null;}
    };
    $rules=(new Policy($registry))->rules();
    ensureMaintenance(str_contains($rules['codecart_notification'],"'resolved','archived'") && !str_contains($rules['codecart_notification'],"'dismissed'"),'Active notices protected');
    ensureMaintenance(!array_intersect(array_keys($rules),array('order','order_history','cart','customer_history')), 'Business records excluded');
    ensureMaintenance(str_contains($rules['session'],'UTC_TIMESTAMP()'),'UTC session expiration');
    $log=$dir.'/error.log';
    $writer=new Log('error.log');
    for ($i=0;$i<20;$i++) { $writer->write('PHP Warning: same warning'); }
    $writer->write('PHP Fatal Error: critical');
    $writer->write('PHP Fatal Error: critical');
    unset($writer);
    $rows=LogInsights::group((string)file_get_contents($log));
    ensureMaintenance(count($rows)===2 && array_sum(array_column($rows,'count'))===22,'Exact warning counts preserved, critical events retained');
    ensureMaintenance(substr_count((string)file_get_contents($log),'same warning')===2,'Duplicate warning storage reduced');
    for ($i=0;$i<5;$i++) {
        $fp=fopen($log,'c+b'); ftruncate($fp,Policy::LOG_BYTES); fclose($fp);
        ensureMaintenance(Rotation::append($log,"next ".$i."\n"),'Rotation succeeded');
    }
    clearstatcache();
    ensureMaintenance(filesize($log)<Policy::LOG_BYTES && is_file($log.'.1') && is_file($log.'.2') && is_file($log.'.3') && !is_file($log.'.4'),'Exactly three archives');
    ensureMaintenance(Rotation::clear($log) && is_file($log.'.3'),'Clear current log preserves archives');
    $expired='cache.test.'.(time()-60);
    $active='cache.test.'.(time()+60);
    foreach (array($expired,$active,'cache.tmp.1234567890','cache.some.lock','module_cache.dat') as $name){file_put_contents($dir.'/'.$name,'fixture');}
    // temp files with a numeric suffix are not native entries and must be preserved.
    ensureMaintenance(Policy::expiredCache($dir)===1,'Only expired native cache removed');
    ensureMaintenance(!is_file($dir.'/'.$expired) && is_file($dir.'/'.$active) && is_file($dir.'/cache.tmp.1234567890') && is_file($dir.'/module_cache.dat'),'Active and non-native files preserved');
    echo "Storage maintenance smoke: OK\n";
} finally { foreach (glob($dir.'/*')?:array() as $file) { @unlink($file); } @rmdir($dir); }
