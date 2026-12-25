<?php
require_once dirname(__DIR__).'/upload/system/library/codecart/src/HomeSeo.php';
use CodeCart\Core\HomeSeo;
$checks=0;
function check($ok,$msg){global $checks; $checks++; if (!$ok) { fwrite(STDERR,"FAIL: $msg\n"); exit(1); }}
$ls=['uk-ua'=>['language_id'=>1,'code'=>'uk-ua','name'=>'Українська'],'ru-ru'=>['language_id'=>3,'code'=>'ru-ru','name'=>'Русский'],'en-gb'=>['language_id'=>5,'code'=>'en-gb','name'=>'English']];
$legacy=['config_meta_title'=>'Legacy &amp; title','config_meta_description'=>'legacy description','config_meta_keyword'=>str_repeat('аб ',110)];
$existing=[1=>['meta_title'=>'Український заголовок'],3=>['meta_title'=>'Русский заголовок'],9=>['meta_title'=>'Retained disabled']];
check(method_exists(HomeSeo::class,'formRows'),'tab data preparation missing');
$rows=HomeSeo::formRows(null,$existing,$ls,'uk-ua',$legacy);
check($rows[1]['meta_title']==='Український заголовок' && $rows[1]['meta_description']==='legacy description','existing default override wins, legacy fallback');
check($rows[1]['meta_keyword']===$legacy['config_meta_keyword'],'legacy keyword preserved');
check($rows[3]['meta_title']==='Русский заголовок' && !isset($rows[5]),'no automatic translation or unrelated row');
$legacyRows=HomeSeo::formRows(null,[],$ls,'uk-ua',$legacy);
check($legacyRows[1]['meta_title']===$legacy['config_meta_title'],'legacy-only migration');
$post=['home_meta_tabs'=>'1','config_language'=>'ru-ru','config_home_meta_localized'=>[1=>['meta_title'=>'New UA','meta_description'=>'UA description'],3=>['meta_title'=>'New RU','meta_description'=>'RU description','meta_keyword'=>'RU keys'],5=>['meta_title'=>'','meta_description'=>''],999=>['meta_title'=>'forged']]];
check(method_exists(HomeSeo::class,'prepareTabPost'),'server-side tab form normalization missing');
$saved=HomeSeo::prepareTabPost($post,$ls,'uk-ua',$existing);
check($saved['config_meta_title']==='New RU' && $saved['config_meta_description']==='RU description' && $saved['config_meta_keyword']==='RU keys','changed default legacy scalar values');
check($saved['config_home_meta_localized'][1]['meta_title']==='New UA' && $saved['config_home_meta_localized'][9]['meta_title']==='Retained disabled' && !isset($saved['config_home_meta_localized'][999]),'translations and inactive preserved, bogus ID rejected');
$blank=$post;$blank['config_home_meta_localized'][3]['meta_title']='';
check(HomeSeo::prepareTabPost($blank,$ls,'uk-ua',$existing)['config_meta_title']==='','blank default title remains blank for validation');
$blankRows=HomeSeo::formRows($blank['config_home_meta_localized'],$existing,$ls,'ru-ru',$legacy);
check($blankRows[3]['meta_title']==='','failed input remains blank instead of reverting');
check(HomeSeo::prepareTabPost($legacy,$ls,'uk-ua',$existing)===$legacy,'legacy client request unchanged');
check(HomeSeo::prepareTabPost($post,[],'uk-ua',$existing)===$post,'no language list retains standard path');
$root=dirname(__DIR__);
foreach(['setting','store_form'] as $name){
 $source=file_get_contents($root.'/upload/admin/view/template/setting/'.$name.'.twig');
 check(str_contains($source,'id="home-meta-language"') && str_contains($source,'href="#home-meta-language-') && !str_contains($source,'<details class="well well-sm">'),'native tabs rather than duplicated details in '.$name);
}
echo "PASS $checks home metadata tab checks\n";
