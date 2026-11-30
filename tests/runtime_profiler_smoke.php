<?php
declare(strict_types=1);
$dir=sys_get_temp_dir().'/cc-runtime-profile-'.bin2hex(random_bytes(8));
mkdir($dir,0700);
define('DIR_LOGS',$dir.'/');
require dirname(__DIR__).'/upload/system/library/codecart/src/RuntimeDiagnostics.php';
require dirname(__DIR__).'/upload/system/library/codecart/src/RequestProfiler.php';
use CodeCart\Core\RuntimeDiagnostics as Runtime;
use CodeCart\Core\RequestProfiler as Profiler;
function checkRuntime($ok,$message) { if (!$ok) { throw new RuntimeException($message); } }
try {
    $snapshot=Runtime::capture();
    checkRuntime($snapshot['profile']==='cli' && $snapshot['sapi']==='cli','Real CLI context');
    checkRuntime(Runtime::save($snapshot) && Runtime::read('cli')===$snapshot,'CLI snapshot roundtrip');
    checkRuntime(Runtime::read('web_catalog')===null,'No invented WEB values');
    $config=new class { public function get($key) {return $key==='config_error_log';} };
    $rows=Runtime::rows($config);
    $indexed=array_column($rows,null,'id');
    checkRuntime($indexed['php_profile.cli.display_errors']['state']==='info','CLI output is not a WEB warning');
    checkRuntime(isset($indexed['php_profile.cli.log_errors'],$indexed['php_profile.web_catalog.snapshot']),'Separate log_errors and missing WEB');
    checkRuntime($indexed['php_profile.cli.store_log']['state']==='ok','Store logging independent from ini');
    $web=$snapshot;
    $web['profile']='web_catalog';
    $web['sapi']='fpm-fcgi';
    $web['ini']['display_errors']=true;
    $web['ini']['log_errors']=false;
    checkRuntime(Runtime::save($web),'Save fixture WEB snapshot');
    $indexed=array_column(Runtime::rows($config),null,'id');
    checkRuntime($indexed['php_profile.web_catalog.display_errors']['state']==='warning' && $indexed['php_profile.web_catalog.log_errors']['state']==='warning','Real WEB flags checked separately');
    $web['at']=time()-172801;
    Runtime::save($web);
    $indexed=array_column(Runtime::rows($config),null,'id');
    checkRuntime($indexed['php_profile.web_catalog.snapshot']['value']==='stale','Old snapshot not treated as current');
    checkRuntime(Profiler::enter('model','foo')===0,'Off by default');
    checkRuntime(Profiler::configure('start') && Profiler::expiration()>time(),'Start session');
    mt_srand(12345);
    $outer=0;
    for ($i=0;$i<100;$i++) { Profiler::begin(); if (($outer=Profiler::enter('controller','product/product/index'))!==0) {break;} }
    checkRuntime($outer>0,'Sample selected');
    $inner=Profiler::sql("SELECT 'secret@example.test'");
    usleep(1000);
    Profiler::leave($inner);
    Profiler::leave($outer);
    Profiler::finishRequest();
    $recent=Profiler::recent();
    checkRuntime(count($recent)===1 && $recent[0]['sql_count']===1,'Request and SQL metrics saved');
    checkRuntime(strpos(json_encode($recent),'secret@example.test')===false,'No SQL values logged');
    $ops=array_column($recent[0]['operations'],null,'name');
    $controller=$ops['controller:product/product/index'];
    checkRuntime($controller['total'] >= $controller['self'] && $recent[0]['sql_ms']>0,'Nested timing');
    checkRuntime(Profiler::configure('stop') && Profiler::configure('clear') && Profiler::recent()===array(),'Stop and clear');
    echo "Runtime and profiler smoke passed.\n";
} finally { foreach (glob($dir.'/*')?:array() as $file) {unlink($file);} rmdir($dir); }
