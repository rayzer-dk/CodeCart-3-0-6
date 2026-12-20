<?php
$root = dirname(__DIR__) . '/upload/';
define('VERSION', '3.0.6.1');
define('DIR_STORAGE', $root . 'system/storage/');
define('DIR_CACHE', DIR_STORAGE . 'cache/');
define('DIR_IMAGE', $root . 'image/');
require $root . 'system/engine/registry.php';
require $root . 'system/engine/controller.php';
require $root . 'system/library/config.php';
require $root . 'system/library/url.php';
require $root . 'admin/controller/extension/dashboard/domovyk.php';
$registry = new Registry();
$config = new Config();
$registry->set('config', $config);
$registry->set('session', (object)['data'=>['user_token'=>'test-token']]);
$registry->set('url', new Url('http://shop.example.test/store/admin/', 'https://shop.example.test/store/admin/'));
$registry->set('language', new class { public function get($key) { return $key; } });
$registry->set('load', new class { public function language($route) {} public function view($route,$data) {return $data;} });
$registry->set('db', new class { public function query($sql){return (object)['row'=>['version'=>'11.8.10']];} });
$registry->set('user', new class { public $deny=''; public function hasPermission($permission,$route){return $permission==='access' && $route!==$this->deny;} });
$config->set('dashboard_codecart_health_status',1);
$controller=new ControllerExtensionDashboardDomovyk($registry);
$check=function($expected) use($controller){
  $actual=$controller->dashboard()['card_links']['http'];
  if($actual!==$expected){throw new RuntimeException('Unexpected HTTP compression link: '.$actual);}
};
$expected='https://shop.example.test/store/admin/index.php?route=common/dashboard&user_token=test-token#ccp-dashboard-performance';
$check($expected);
$config->set('dashboard_codecart_health_performance_status',0); $check('');
$config->set('dashboard_codecart_health_performance_status',1); $check($expected);
$registry->get('user')->deny='extension/dashboard/codecart_health'; $check('');
$registry->get('user')->deny=''; $config->set('dashboard_codecart_health_status',0); $check('');
echo "PASS: HTTP compression uses authenticated dashboard URL and respects permissions/settings.\n";
