<?php
require __DIR__.'/../upload/system/library/codecart/src/WebVitals.php';
require __DIR__.'/../upload/system/library/codecart/src/SeoPolicy.php';
require __DIR__.'/../upload/system/library/codecart/src/CookieConsent.php';
require __DIR__.'/../upload/system/engine/controller.php';
require __DIR__.'/../upload/catalog/controller/extension/analytics/codecart_vitals.php';
function codecart_is_https($server=[]):bool { return true; }

use CodeCart\Core\WebVitals;

function verify($condition,string $message):void { if (!$condition) { throw new RuntimeException($message); } }
$config=new class {
    public $data=[];
    public function get($key) { return $this->data[$key]??null; }
};
$request=new class { public $cookie=[]; public $server=[]; public $get=[]; };
$response=new class {
    public $status=200; public $output='';
    public function getStatusCode(){return $this->status;}
    public function setStatusCode($code){$this->status=$code;}
    public function setOutput($output){$this->output=$output;}
    public function addHeader($header){}
};
$registry=new class($config,$request,$response) {
    private $items;
    public function __construct($config,$request,$response) { $this->items=['config'=>$config,'request'=>$request,'response'=>$response]; }
    public function get($key) { return $this->items[$key]??null; }
};
verify(!WebVitals::enabled($config,'rum'),'Off by default');
$config->data=['analytics_codecart_vitals_status'=>1,'analytics_codecart_vitals_scope'=>0,'analytics_codecart_vitals_rum'=>1,'config_store_id'=>0];
verify(WebVitals::enabled($config,'rum'),'Store explicitly enabled');
$config->data['config_store_id']=2;
verify(!WebVitals::enabled($config,'rum'),'Inherited config must be off for secondary store');
$config->data['analytics_codecart_vitals_scope']=2;
verify(WebVitals::enabled($config,'rum'),'Secondary explicit scope');
verify(WebVitals::pageScope(['route'=>'checkout/checkout'])==='','Exclude checkout');
verify(WebVitals::pageScope(['route'=>'product/search','search'=>'private search'])==='','Exclude search');
verify(WebVitals::pageScope(['route'=>'product/product','product_id'=>123])==='product','Public scope');
$controller=new ControllerExtensionAnalyticsCodeCartVitals($registry);
$request->server=['REQUEST_METHOD'=>'GET'];$request->get=['route'=>'product/product'];
verify($controller->index()==='', 'No analytics script without native consent');
$config->data['config_cookie_consent_status']=1;
$request->cookie=['CCPCONSENT'=>rawurlencode('{"v":1,"a":0}')];
verify($controller->index()==='', 'No analytics script after refusal');
$controller->collect();
verify($response->status===403 && $response->output==='{"accepted":false}', 'Collector rejects absent permission before reading input');
$response->status=200;

$base='https://shop.example/store/';
$server=['REQUEST_METHOD'=>'POST','CONTENT_TYPE'=>'application/json; charset=utf-8','HTTP_ORIGIN'=>'https://shop.example','HTTP_SEC_FETCH_SITE'=>'same-origin','CONTENT_LENGTH'=>64];
verify(WebVitals::acceptedRequest($server,$base),'same origin accepted');
foreach ([['HTTP_ORIGIN'=>'https://other.example'],['HTTP_SEC_FETCH_SITE'=>'cross-site'],['CONTENT_TYPE'=>'text/plain'],['CONTENT_LENGTH'=>513],['REQUEST_METHOD'=>'GET']] as $bad) {
    verify(!WebVitals::acceptedRequest(array_replace($server,$bad),$base),'Bad ingress rejected');
}
$payload=WebVitals::acceptedPayload('{"scope":"product","metrics":{"LCP":2500,"CLS":0}}');
verify(count($payload['metrics'])===2 && !isset($payload['metrics']['INP']),'Missing metric stays absent, CLS zero valid');
foreach (['{"scope":"checkout","metrics":{"LCP":1}}','{"scope":"product","metrics":{"LCP":-1}}','{"scope":"product","metrics":{"INP":"1"}}','{"scope":"product","metrics":{"LCP":1,"id":"secret"}}','{"scope":"product","metrics":{"LCP":1},"url":"secret"}','{"scope":"product","metrics":{"LCP":1e999}}',str_repeat('x',513)] as $bad) {
    verify(WebVitals::acceptedPayload($bad)===[],'Invalid payload rejected');
}
verify(WebVitals::declaredCrawler(['REQUEST_METHOD'=>'GET','HTTP_USER_AGENT'=>'Googlebot']),'Declared bot sample');
verify(!WebVitals::declaredCrawler(['REQUEST_METHOD'=>'GET','HTTP_USER_AGENT'=>'Mozilla/5.0']),'Browser not crawler');
$config->data['config_seo_filter_index_mode']='allowlist';
$config->data['config_seo_filter_allowlist']='20:3,7';
$config->data['config_seo_presentation_noindex']=1;
$policy=new \CodeCart\Core\SeoPolicy($registry);
$flags=WebVitals::crawlFlags(['route'=>'product/category','path'=>'10_20','filter'=>'7,3,7','page'=>'2'],$policy);
verify(isset($flags['allowlisted'],$flags['multi_filter'],$flags['noncanonical'],$flags['pagination']) && !isset($flags['noindex']),'Recognize legitimate allowlisted facet');
$flags=WebVitals::crawlFlags(['route'=>'product/category','path'=>'20','filter'=>'99','sort'=>'name'],$policy);
verify(isset($flags['noindex'],$flags['presentation']) && !isset($flags['allowlisted']),'Other filters remain noindex');
$flags=WebVitals::crawlFlags(['route'=>'product/category','path'=>'20','sort'=>'name'],$policy);
verify(isset($flags['noindex'],$flags['presentation']) && !isset($flags['filtered']),'Presentation-only variants follow native noindex policy');
$flags=WebVitals::crawlFlags(['route'=>'product/category','path'=>'20'],$policy);
verify(!isset($flags['noindex']) && !isset($flags['presentation']) && !isset($flags['filtered']),'Ordinary category remains indexable');
$config->data['config_seo_presentation_noindex']=0;
$flags=WebVitals::crawlFlags(['route'=>'product/category','path'=>'20','limit'=>'20'],$policy);
verify(isset($flags['presentation']) && !isset($flags['noindex']),'Configured presentation indexing remains unchanged');
$config->data['config_seo_presentation_noindex']=1;
$flags=WebVitals::crawlFlags(['route'=>'product/category','path'=>'20','filter'=>['private']],$policy);
verify(isset($flags['invalid_filter']),'Reject invalid filter input without exception');
verify(WebVitals::crawlFlags(['route'=>'account/account','path'=>'20'],$policy)===[],'No account diagnostics');

$root=sys_get_temp_dir().'/codecart-vitals-test-'.bin2hex(random_bytes(6));
$store=new WebVitals($root,2);
$other=new WebVitals($root,1);
try {
    verify($store->recordRum($payload,100),'Store accepted real-shaped metrics');
    verify($store->recordRum(['scope'=>'product','metrics'=>['LCP'=>4000,'INP'=>200]],100),'Second lifecycle');
    verify($store->recordCrawl(['requests'=>1,'filtered'=>1,'allowlisted'=>1],100),'Crawl count');
    $report=$store->report(100);
    verify($report['vitals']['all']['LCP']['count']===2 && $report['vitals']['all']['LCP']['upper']===4000,'Histogram p75 upper bound');
    verify($report['vitals']['product']['INP']['count']===1 && $report['vitals']['product']['CLS']['count']===1,'Separate denominator per metric');
    verify($report['vitals']['home']['INP']['upper']===null,'No measurement not zero');
    verify($report['crawl']['allowlisted']===1,'Count by flags');
    verify($other->report(100)['vitals']['all']['LCP']['count']===0,'Isolated store');
    verify($store->report(128)['vitals']['all']['LCP']['count']===0,'Expired slot not reported');
    $path=$root.'/store-2-slot-'.(100%WebVitals::DAYS).'.json';
    $raw=file_get_contents($path);
    verify(strpos($raw,'private')===false && strpos($raw,'https')===false,'Aggregate contains no raw URL');
    $data=json_decode($raw,true);
    $data['rum_count']=WebVitals::DAILY_CAP;
    file_put_contents($path,json_encode($data));
    verify(!$store->recordRum($payload,100),'Daily cap');
    verify($store->recordRum($payload,128),'Slot rotation');
    verify($store->report(128)['vitals']['product']['LCP']['count']===1,'Expired data replaced');
    verify(count(glob($root.'/*.json'))===1,'Slot storage bounded');
} finally {
    foreach (glob($root.'/*')?:[] as $path) { unlink($path); }
    if (is_dir($root)) { rmdir($root); }
}
echo "PASS: Web Vitals consent contract inputs, histogram, store isolation, bounds and native filter diagnostics.\n";
