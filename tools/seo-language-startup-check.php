<?php
/** Test native language selection before SeoPro parses SEO slugs. */
namespace Cart {
 class Customer {public function __construct($r){} public function isLogged(){return false;} }
 class Currency {public function __construct($r){} }
 class Tax {public function __construct($r){}public function setStoreAddress($a,$b){} }
 class Weight {public function __construct($r){} }
 class Length {public function __construct($r){} }
 class Cart {public function __construct($r){} }
}
namespace {
ob_start();
require_once __DIR__.'/seo-language-url-check.php';
if (!defined('HTTP_SERVER')) define('HTTP_SERVER', 'https://shop.test/');
if (!defined('HTTPS_SERVER')) define('HTTPS_SERVER', 'https://shop.test/');
// The production config defines this for storefront image lookups. Use actual
// tracked image fixtures so localized logo resolution is tested, not mocked out.
if (!defined('DIR_IMAGE')) define('DIR_IMAGE', __DIR__.'/../upload/image/');
class Encryption {}
class LanguageModel {public $prefixMode=true;public function __construct($enabled){$this->prefixMode=$enabled;}public function getLanguages(){return array(
 'uk-ua'=>array('code'=>'uk-ua','name'=>'Українська','status'=>1,'language_id'=>1,'url_prefix'=>'','locale'=>'uk_UA'),
 'ru-ru'=>array('code'=>'ru-ru','name'=>'Русский','status'=>1,'language_id'=>2,'url_prefix'=>$this->prefixMode?'ru':'','locale'=>'ru_RU'),
);}}
class CurrencyModel {public function getCurrencies(){return array('UAH'=>array('code'=>'UAH'));}}
class LoadMock {private $r;private $enabled;public function __construct($r,$enabled){$this->r=$r;$this->enabled=$enabled;}public function model($name){if($name==='localisation/language')$this->r->set('model_localisation_language',new LanguageModel($this->enabled));if($name==='localisation/currency')$this->r->set('model_localisation_currency',new CurrencyModel());}}
class StartupDB extends DB {
 private $settings;
 private $storeId;
 public function __construct(array $settings, int $storeId = 0) {$this->settings=$settings;$this->storeId=$storeId;}
 public function query($sql) {
  if (strpos($sql,' FROM oc_store ')!==false) return new DataResult($this->storeId ? array(array('store_id'=>$this->storeId)) : array());
  if (strpos($sql,' FROM `oc_setting` ')!==false) return new DataResult($this->settings);
  return parent::query($sql);
 }
}
function settingRow($key,$value,$storeId=0) {
 return array('key'=>$key,'value'=>is_array($value)?json_encode($value):$value,'serialized'=>is_array($value)?1:0,'store_id'=>$storeId);
}
require_once __DIR__.'/../upload/catalog/controller/startup/startup.php';
function runStartup($path,$selector,$cookieSession='uk-ua',$enabled=true,array $settings=array(),int $storeId=0){
 $r=setup('/','','uk-ua','',false,false,false,false);
 $config=$r->get('config');$config->set('config_seo_url',1);$config->set('config_language','uk-ua');$config->set('config_currency','UAH');
 $req=$r->get('request');$req->server['HTTP_HOST']='shop.test';$req->server['PHP_SELF']='/index.php';
 $req->server['REQUEST_URI']=$path.($selector!==''?'?language='.$selector:'');
 $req->get=array();$req->cookie=array();
 if($selector!=='')$req->get['language']=$selector;
 $str=trim($path,'/');if($str!=='')$req->get['_route_']=$str;
 $r->set('db',new StartupDB($settings,$storeId));$r->set('load',new LoadMock($r,$enabled));
 $r->set('session',(object)array('data'=>array('language'=>$cookieSession)));
 $r->set('customer',new \Cart\Customer($r));
 (new \ControllerStartupStartup($r))->index();
 return $r;
}
$r=runStartup('/uk-product/','ru-ru');
check('startup legacy query selects target language',$r->get('session')->data['language'],'ru-ru');
check('startup native language prefix derived from DB',$r->get('config')->get('codecart_language_prefix_current'),'ru');
check('startup legacy query recognized',$r->get('config')->get('codecart_language_legacy_query'),1);
$r=runStartup('/ru/ru-product/','uk-ua');
check('real language folder overrides query',$r->get('session')->data['language'],'ru-ru');
check('folder stripped before SeoPro',$r->get('request')->get['_route_'],'ru-product');
$r=runStartup('/uk-product/','','ru-ru');
check('unprefixed URL belongs to main language',$r->get('session')->data['language'],'uk-ua');
$r=runStartup('/uk-product/','ru-ru','uk-ua',false);
check('no native prefix keeps previous language behavior',$r->get('session')->data['language'],'uk-ua');
// Actual StoreLocale settings read through catalog startup must localize only
// the requested shop/language, preserving default and missing/invalid fields.
$settings=array(
 settingRow('config_name','Магазин'),
 settingRow('config_owner','Власник'),
 settingRow('config_address','Адреса'),
 settingRow('config_logo','no_image.webp'),
 settingRow('config_store_localized',array(1=>array('name'=>'Не замінювати'),2=>array('name'=>'Магазин RU','owner'=>'','address'=>'Адрес RU','logo'=>'codecart_add_image.webp')))
);
$r=runStartup('/ru/ru-product/','','uk-ua',true,$settings);
check('localized storefront name',$r->get('config')->get('config_name'),'Магазин RU');
check('localized storefront address',$r->get('config')->get('config_address'),'Адрес RU');
check('localized valid storefront logo',$r->get('config')->get('config_logo'),'codecart_add_image.webp');
check('empty localized owner inherits legacy',$r->get('config')->get('config_owner'),'Власник');
$r=runStartup('/uk-product/','','ru-ru',true,$settings);
check('default storefront scalar name preserved',$r->get('config')->get('config_name'),'Магазин');
check('default storefront scalar logo preserved',$r->get('config')->get('config_logo'),'no_image.webp');
$settings[4]=settingRow('config_store_localized',array(2=>array('logo'=>'missing-test-logo.webp')));
$r=runStartup('/ru/ru-product/','','uk-ua',true,$settings);
check('invalid localized logo inherits legacy',$r->get('config')->get('config_logo'),'no_image.webp');
$r=runStartup('/ru/ru-product/','','uk-ua',true,$settings,3);
check('secondary shop does not inherit localized identity',$r->get('config')->get('config_store_localized'),array());
check('secondary shop legacy logo preserved',$r->get('config')->get('config_logo'),'no_image.webp');
$settings[]=settingRow('config_store_localized',array(2=>array('name'=>'Другий магазин RU','logo'=>'codecart_add_image.webp')),3);
$r=runStartup('/ru/ru-product/','','uk-ua',true,$settings,3);
check('secondary shop localized identity',$r->get('config')->get('config_name'),'Другий магазин RU');
check('secondary shop localized logo',$r->get('config')->get('config_logo'),'codecart_add_image.webp');
echo "Startup language regression tests completed.\n";
ob_end_flush();
}
