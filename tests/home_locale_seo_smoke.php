<?php
require_once dirname(__DIR__).'/upload/system/library/codecart/src/HomeSeo.php';
require_once dirname(__DIR__).'/upload/system/library/codecart/src/SeoPolicy.php';
use CodeCart\Core\HomeSeo;
use CodeCart\Core\SeoPolicy;
class HomeSeoTestConfig {public $values; public function __construct($v){$this->values=$v;} public function get($k){return $this->values[$k]??null;}}
$errors=array(); $checks=0; $check=function($ok,$msg)use(&$errors,&$checks){$checks++;if(!$ok){$errors[]=$msg;}};
$ls=array('uk-ua'=>array('status'=>1,'language_id'=>1,'url_prefix'=>''),'ru-ru'=>array('status'=>1,'language_id'=>3,'url_prefix'=>'ru'),'en-gb'=>array('status'=>1,'language_id'=>5,'url_prefix'=>'en'),'da-dk'=>array('status'=>0,'language_id'=>8,'url_prefix'=>'da'));
$config=new HomeSeoTestConfig(array('config_url'=>'http://example.test/shop/','config_ssl'=>'https://example.test/shop/','config_language'=>'uk-ua','codecart_language_prefix_enabled'=>1,'langdir_status'=>0,'langdir_off'=>1,'langdir_dir'=>array(1=>'old',3=>'oldru',5=>'olden'),'config_meta_title'=>'Legacy','config_meta_description'=>'legacy desc','config_meta_keyword'=>'legacy keywords'));
$urls=HomeSeo::folderUrls($config,$ls,true);
$check($urls===array(1=>'https://example.test/shop/',3=>'https://example.test/shop/ru/',5=>'https://example.test/shop/en/'),'native configured language roots, secure scheme, subdirectory, inactive omitted, disabled external ignored');
$check(HomeSeo::folderUrls($config,$ls,false)[5]==='http://example.test/shop/en/','HTTP root');
$candidates=array();foreach($ls as $code=>$row){$id=$row['language_id'];if(isset($urls[$id])){$candidates[$code]=array('codes'=>SeoPolicy::normalizeHreflangs($code),'href'=>$urls[$id]);}}
foreach(array('uk-ua','ru-ru','en-gb') as $self){$set=SeoPolicy::buildHreflangSet($candidates,$self,'uk-ua');$check(count($set)===4,'reciprocal cluster '.$self);$check(end($set)===array('hreflang'=>'x-default','href'=>$urls[1]),'x-default '.$self);}
$config->values['codecart_language_prefix_enabled']=0;$check(HomeSeo::folderUrls($config,$ls,true)===array(),'cookie-only variants not invented');
$config->values['langdir_status']=1;$config->values['langdir_dir']=array(1=>'ua',3=>'russian',5=>'english');
$check(HomeSeo::folderUrls($config,$ls,true)===array(1=>'https://example.test/shop/',3=>'https://example.test/shop/russian/',5=>'https://example.test/shop/english/'),'legacy LangDir directory support');
$config->values['langdir_off']=0;$check(HomeSeo::folderUrls($config,$ls,true)[1]==='https://example.test/shop/ua/','legacy LangDir default prefix');
$config->values['langdir_dir']=array(1=>'../bad',3=>'same',5=>'same');$check(HomeSeo::folderUrls($config,$ls,true)===array(),'malformed and duplicate configured roots rejected');
$ls['ru-ru']['url_prefix']='russian';$ls['en-gb']['url_prefix']='english';$config->values['langdir_status']=0;$config->values['codecart_language_prefix_enabled']=1;$check(HomeSeo::folderUrls($config,$ls,true)[3]==='https://example.test/shop/russian/','arbitrary native prefix, not language hardcode');
$existing=array(3=>array('meta_description'=>'RU retained'),8=>array('meta_title'=>'inactive preserved'));
$clean=HomeSeo::sanitize(array(1=>array('meta_title'=>'Українська','meta_description'=>'Опис'),3=>array('meta_title'=>'Русский'),5=>array('meta_title'=>'English','meta_description'=>'','meta_keyword'=>'keywords'),999=>array('meta_title'=>'forged')), $existing,array(1,3,5));
$check(!isset($clean[999])&&$clean[8]['meta_title']==='inactive preserved','unrecognized locale excluded, older settings preserved');$check($clean[3]['meta_description']==='RU retained','partial update preserves omitted field');
$config->values['config_home_meta_localized']=$clean;
$check(HomeSeo::meta($config,1)['meta_title']==='Українська','UA meta title');$check(HomeSeo::meta($config,3)['meta_title']==='Русский','RU meta title');$check(HomeSeo::meta($config,5)===array('meta_title'=>'English','meta_description'=>'legacy desc','meta_keyword'=>'keywords'),'English title and per-field fallback');
$check(HomeSeo::meta($config,11)['meta_title']==='Legacy','legacy unchanged for unknown language');
$check(HomeSeo::sanitize(null,$clean,array(1,3,5))===$clean,'old admin client without localized field does not delete custom settings');
$encoded=HomeSeo::sanitize(array(1=>array('meta_title'=>'Pumps &amp; Tools')),[],[1]);
$check($encoded[1]['meta_title']==='Pumps &amp; Tools' && html_entity_decode($encoded[1]['meta_title'],ENT_QUOTES,'UTF-8')==='Pumps & Tools','stored encoded metadata decodes once for form');
$long=HomeSeo::sanitize([1=>['meta_title'=>str_repeat('У',300)]],[],[1]);$check(mb_strlen($long[1]['meta_title'])===255,'UTF-8 title length bounds');
if($errors){fwrite(STDERR,implode("\n",$errors)."\n");exit(1);}echo "PASS $checks home locale canonical/hreflang and metadata settings assertions\n";
