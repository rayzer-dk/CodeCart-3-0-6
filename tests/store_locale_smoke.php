<?php
require dirname(__DIR__).'/upload/system/library/codecart/src/HomeSeo.php';
require dirname(__DIR__).'/upload/system/library/codecart/src/StoreLocale.php';
use CodeCart\Core\StoreLocale;
$root=dirname(__DIR__).'/upload/image/';
$logo='catalog/logo.webp';
if (!is_file($root.$logo)) { $logo='no_image.webp'; }
$check=0; function test($ok,$msg){global $check; $check++; if(!$ok){fwrite(STDERR,"FAIL $msg\n"); exit(1);}}
$languages=[['language_id'=>1,'code'=>'uk-ua'],['language_id'=>3,'code'=>'ru-ru'],['language_id'=>5,'code'=>'en-gb']];
$legacy=['config_name'=>'UA','config_owner'=>'Власник','config_address'=>"Київ\nВулиця",'config_open'=>"Пн\nПт",'config_comment'=>'Сервіс','config_logo'=>$logo,'config_email'=>'example@test.local'];
$rows=StoreLocale::formRows([],$languages,'uk-ua',$legacy,$root);
test($rows[1]['address']==="Київ\nВулиця" && $rows[1]['logo']===$logo,'legacy migration retains multiline address and logo');
$given=[1=>['name'=>'UA','owner'=>'Власник','address'=>"Київ\nВулиця",'open'=>'','comment'=>'','logo'=>$logo],3=>['name'=>'RU','owner'=>'Владелец','address'=>'Киев','comment'=>'Сервис','logo'=>'../not-image.php'],5=>['name'=>'EN','address'=>'','logo'=>''],9=>['name'=>'Forged']];
$old=[9=>['name'=>'Disabled retained']];
$post=['store_locale_tabs'=>'1','config_language'=>'uk-ua','config_store_localized'=>$given];
$out=StoreLocale::preparePost($post,$languages,'uk-ua',$legacy,$old,$root);
test($out['config_name']==='UA' && $out['config_open']==='' && $out['config_logo']===$logo,'default scalar settings synchronized, explicit clear');
test($out['config_store_localized'][3]['logo']==='' && $out['config_store_localized'][9]['name']==='Disabled retained','invalid logo rejected and disabled language retained');
test($out['config_store_localized'][3]['name']==='RU','translation persisted');
$switched=$post;$switched['config_language']='en-gb';
$out=StoreLocale::preparePost($switched,$languages,'uk-ua',$legacy,$old,$root);
test($out['config_name']==='EN' && $out['config_address']==="Київ\nВулиця" && $out['config_logo']===$logo,'changing default preserves untranslated scalar values');
test($out['config_store_localized'][1]['name']==='UA','previous default retained');
$oldForm=['config_name'=>'UA edited','config_language'=>'uk-ua'];
$out=StoreLocale::preparePost($oldForm,$languages,'uk-ua',$legacy,[3=>['name'=>'RU']],$root);
test($out['config_store_localized'][3]['name']==='RU','legacy client preserves localized values');
test(!isset(StoreLocale::preparePost(['config_store_localized'=>[999=>['logo'=>'../bad.png']]],$languages,'uk-ua',$legacy,[],$root)['config_store_localized']),'markerless malformed map is not persisted');
$globalChange=StoreLocale::preparePost(['config_name'=>'EN edited','config_language'=>'en-gb'],$languages,'uk-ua',$legacy,[3=>['name'=>'RU']],$root);
test($globalChange['config_store_localized'][1]['name']==='UA' && $globalChange['config_store_localized'][5]['name']==='EN edited','legacy client changing default preserves old default and updates new');
test(StoreLocale::logoPath('../x.php',$root)==='' && StoreLocale::logoPath('https://test.local/logo.png',$root)==='' && StoreLocale::logoPath($logo,$root)===$logo,'logo path checks');
class FixtureConfig { public function __construct(public array $settings){} public function get($k){ return $this->settings[$k]??null; } public function set($k,$v){$this->settings[$k]=$v;} }
$c=new FixtureConfig($legacy+['config_store_localized'=>[3=>['name'=>'RU','address'=>'Киев','comment'=>'','logo'=>''],5=>['name'=>'EN','logo'=>'../bad.png']]]);
StoreLocale::apply($c,3,$root);
test($c->get('config_name')==='RU' && $c->get('config_address')==='Киев' && $c->get('config_comment')==='Сервіс' && $c->get('config_logo')===$logo,'runtime locale and per-field fallback');
test($c->get('config_email')==='example@test.local','shared settings unaffected');
$c=new FixtureConfig($legacy+['config_store_localized'=>[5=>['name'=>'EN','logo'=>'../bad.png']]]);
StoreLocale::apply($c,5,$root);
test($c->get('config_logo')===$logo,'invalid localized image cannot override valid legacy logo');
echo "PASS $check store locale assertions\n";
