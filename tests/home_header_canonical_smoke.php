<?php
/** Regression for legacy homepage canonical overrides and localized alternate links. */
declare(strict_types=1);
$root = getenv('CODECART_TEST_ROOT') ?: dirname(__DIR__);
$base = getenv('CODECART_BASE_ROOT') ?: $root;
require $base.'/upload/system/library/codecart/src/HomeSeo.php';
require $base.'/upload/system/library/codecart/src/SeoPolicy.php';
require $base.'/upload/system/engine/controller.php';
require $base.'/upload/system/library/document.php';
require $root.'/upload/catalog/controller/common/header.php';

$check = 0;
function expectHome($ok, string $message): void {
    global $check; $check++;
    if (!$ok) { fwrite(STDERR,"FAIL ".$message.PHP_EOL); exit(1); }
}
$config = new class {
    public $values = array();
    public function get($key) { return $this->values[$key] ?? null; }
    public function set($key,$value) { $this->values[$key]=$value; }
};
$model = new class {
    public $languages;
    public function getLanguages() { return $this->languages; }
};
$load = new class {
    public function model($route) { if($route!=='localisation/language') throw new RuntimeException($route); }
};
$response = new class {
    public $status = 200;
    public function getStatusCode() { return $this->status; }
};
$request = (object) array('get'=>array(),'server'=>array('REQUEST_METHOD'=>'GET'));
$document = new Document();
$url = new class {
    public function link($route,$query,$secure) { return 'https://example.test/shop/'; }
};
$registry = new class(compact('config','load','response','request','document','url') + array('model_localisation_language'=>$model)) {
    private $items;
    public function __construct($items) { $this->items=$items; }
    public function get($key) { return $this->items[$key]??null; }
};
$controller = new ControllerCommonHeader($registry);
$normalize = new ReflectionMethod($controller,'normalizeHomeCanonical');
$canonical = new ReflectionMethod($controller,'getCanonicalUrl');
$alternate = new ReflectionMethod($controller,'buildAlternateLinks');
foreach (array($normalize,$canonical,$alternate) as $method) $method->setAccessible(true);
$native = array(
    'config_url'=>'http://example.test/shop/',
    'config_ssl'=>'https://example.test/shop/',
    'config_language'=>'uk-ua',
    'codecart_language_prefix_enabled'=>1,
    'config_seo_url'=>1,'langdir_status'=>0,
    'langdir_dir'=>array(1=>'staleru',3=>'staleua',4=>'staleen'),
    'langdir_off'=>1
);
// Language IDs need not be ordered by store default.
$model->languages = array(
    'ru-ru'=>array('language_id'=>1,'status'=>1,'url_prefix'=>'ru'),
    'uk-ua'=>array('language_id'=>3,'status'=>1,'url_prefix'=>''),
    'en-gb'=>array('language_id'=>4,'status'=>1,'url_prefix'=>'en'),
    'da-dk'=>array('language_id'=>8,'status'=>0,'url_prefix'=>'da')
);
$baseUrl = 'https://example.test/shop/';
$oldLinks=array(
    array('href'=>$baseUrl.'favicon.ico','rel'=>'icon'),
    array('href'=>$baseUrl,'rel'=>'canonical'),
    array('href'=>$baseUrl.'old/','rel'=>'Canonical')
);
function checkCluster($controller,$normalize,$canonical,$alternate,$oldLinks,$config,$roots,$routeName='common/home'): void {
    global $request;
    foreach ($roots as $id=>$root) {
        $request->get=array('route'=>$routeName);
        $config->set('config_language_id',$id);
        $config->set('codecart_language_prefix_current',trim((string)parse_url($root,PHP_URL_PATH),'/'));
        $saved=$config->values;
        $links=$normalize->invoke($controller,$oldLinks,true);
        expectHome($canonical->invoke($controller,$links)===$root,'self canonical locale '.$id);
        expectHome(count(array_filter($links,fn($l)=>strcasecmp($l['rel'],'canonical')===0))===1,'only one canonical');
        expectHome(in_array($oldLinks[0],$links,true),'icon retained');
        $alts=$alternate->invoke($controller,$canonical->invoke($controller,$links),true);
        $map=array_column($alts,'href','hreflang');
        expectHome($map===array('ru-RU'=>$roots[1],'uk-UA'=>$roots[3],'en-GB'=>$roots[4],'x-default'=>$roots[3]),'reciprocal cluster locale '.$id);
        expectHome($config->values===$saved,'configuration restored');
    }
}
$config->values=$native;
checkCluster($controller,$normalize,$canonical,$alternate,$oldLinks,$config,array(1=>$baseUrl.'ru/',3=>$baseUrl,4=>$baseUrl.'en/'));
$request->get=array();
$config->set('config_language_id',4);
expectHome($canonical->invoke($controller,$normalize->invoke($controller,$oldLinks,true))===$baseUrl.'en/','missing route default is home');
// No request URI or cookie may override the selected language folder.
$request->get=array('route'=>'common/home');
$request->cookie=array('language'=>'ru-ru');
$request->server['REQUEST_URI']='/shop/ru/';
expectHome($canonical->invoke($controller,$normalize->invoke($controller,$oldLinks,true))===$baseUrl.'en/','request/cookie cannot infer root');
$config->set('langdir_status',1);
$config->set('langdir_dir',array(1=>'russian',3=>'ukrainian',4=>'english'));
checkCluster($controller,$normalize,$canonical,$alternate,$oldLinks,$config,array(1=>$baseUrl.'russian/',3=>$baseUrl,4=>$baseUrl.'english/'));
$config->set('langdir_status',0);
$config->set('codecart_language_prefix_enabled',0);
expectHome($normalize->invoke($controller,$oldLinks,true)===$oldLinks,'cookie-only routes unchanged');
$config->set('config_seo_url',0);
expectHome($alternate->invoke($controller,$baseUrl,true)===array(),'cookie-only alternate set suppressed');
$config->values=$native;
$config->set('config_language_id',8);
expectHome($normalize->invoke($controller,$oldLinks,true)===$oldLinks,'disabled locale never invents URL');
$config->set('config_language_id',4);
$request->get=array('route'=>'product/product','product_id'=>100);
expectHome($normalize->invoke($controller,$oldLinks,true)===$oldLinks,'non-home canonical untouched');
$request->get=array('route'=>'common/home');
$response->status=404;
expectHome($normalize->invoke($controller,$oldLinks,true)===$oldLinks,'error response canonical untouched');
expectHome($alternate->invoke($controller,$baseUrl,true)===array(),'error response alternate suppressed');
$response->status=200;
$document->setRobots('noindex,follow');
expectHome($alternate->invoke($controller,$baseUrl.'en/',true)===array(),'noindex alternate suppressed');
$document->setRobots('');
$model->languages['en-gb']['url_prefix']='ru';
expectHome($normalize->invoke($controller,$oldLinks,true)===$oldLinks,'ambiguous configured roots unchanged');
echo "PASS $check home header canonical and alternate assertions\n";
