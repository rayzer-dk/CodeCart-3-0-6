<?php
declare(strict_types=1);
require __DIR__.'/../upload/system/library/codecart/src/SeoPolicy.php';
require __DIR__.'/../upload/system/library/document.php';
use CodeCart\Core\SeoPolicy;
$config=new class {
    public $values=array();
    public function get($key) { return $this->values[$key]??null; }
};
$request=(object)array('get'=>array(),'server'=>array('REQUEST_METHOD'=>'GET','HTTPS'=>'on'));
$document=new Document();
$response=new class {
    public $status=200; public $location='';
    public function redirect($url,$status) { $this->location=$url; $this->status=$status; }
    public function setStatusCode($status) { $this->status=$status; }
};
$url=new class {
    public function link($route,$query,$secure=false) { return ($secure?'https':'http').'://example.com/index.php?route='.$route.($query?'&'.$query:''); }
};
$load=new class {
    public $called='';
    public function controller($route) { $this->called=$route; }
};
$registry=new class(compact('config','request','document','response','url','load')) {
    private $items;
    public function __construct($items) { $this->items=$items; }
    public function get($key) { return $this->items[$key]??null; }
};
$policy=new SeoPolicy($registry);
function expectSeo($ok,string $label): void { if (!$ok) { throw new RuntimeException($label); } echo "PASS: ".$label.PHP_EOL; }
foreach (array(
    array(null,0,20,200,1),array('1',0,20,301,1),array('0',100,20,301,1),
    array('2',0,20,404,2),array('5',100,20,200,5),array('6',100,20,404,6),
    array('0002',100,20,301,2),array('abc',100,20,404,1),
    array('-2',100,20,404,1),array(array('1'),100,20,404,1),
    array('999999999999999999999999',100,20,404,2147483647)
) as $i=>$case) {
    list($raw,$total,$limit,$status,$page)=$case;
    $d=$policy->paginationDecision($raw,$total,$limit);
    expectSeo($d['status']===$status && $d['page']===$page,'Pagination case '.$i);
}
$config->values['config_seo_pagination_mode']='301';
$request->get=array('route'=>'product/category','path'=>'20','filter'=>'1,2','sort'=>'pd.name','page'=>'99','return'=>'https://bad.example');
expectSeo($policy->handlePagination('product/category','99',100,20)&&$response->status===301&&str_contains($response->location,'page=5')&&str_contains($response->location,'filter=1%2C2')&&!str_contains($response->location,'return='),'301 preserves filtered listing, ignores arbitrary target');
$config->values['config_seo_pagination_mode']='legacy';
expectSeo($policy->paginationDecision('99',100,20)['status']===200,'Legacy mode retains response');
$config->values['config_seo_pagination_mode']='404';
$document->addLink('https://example.com/category?page=99','canonical');
$document->addLink('https://example.com/icon.png','icon');
expectSeo($policy->handlePagination('product/category','99',100,20)&&$response->status===404&&$load->called==='error/not_found'&&$document->getRobots()==='noindex,follow'&&count($document->getLinks())===1,'404 clears canonical and calls normal error layout');
$request->server['HTTP_X_REQUESTED_WITH']='XMLHttpRequest';
expectSeo(!$policy->handlePagination('product/category','99',100,20),'AJAX remains compatible');
expectSeo(SeoPolicy::normalizeHreflangs('uk, uk-ua, UK-UA; en-GB')===array('uk','uk-UA','en-GB'),'Regional tags normalized and deduplicated');
expectSeo(SeoPolicy::normalizeHreflangs('zh-Hant-TW')===array('zh-Hant-TW'),'Script and region accepted');
foreach (array('ua','en-UK','xx-XX','en-999','x-default','<script>') as $bad) { expectSeo(SeoPolicy::normalizeHreflangs($bad)===null,'Invalid hreflang rejected: '.$bad); }
$config->values['codecart_hreflang_2']='ru, ru-UA';
expectSeo($policy->languageHreflangs(2,'ru-ru')===array('ru','ru-UA')&&$policy->languageHreflangs(1,'uk-ua')===array('uk-UA'),'Language alias override and default');
$candidates=array('uk-ua'=>array('href'=>'https://example.com/p','codes'=>array('uk','uk-UA')),'ru-ru'=>array('href'=>'https://example.com/ru/p','codes'=>array('ru','ru-UA')));
$links=SeoPolicy::buildHreflangSet($candidates,'ru-ru','uk-ua');
expectSeo(count($links)===5&&end($links)===array('hreflang'=>'x-default','href'=>'https://example.com/p'),'Regional aliases and stable x-default');
$candidates['ru-ru']['href']='https://example.com/p';
expectSeo(!SeoPolicy::buildHreflangSet($candidates,'uk-ua','uk-ua'),'Cookie-only language URLs rejected');
$candidates['ru-ru']['href']='https://other.example/p';
$links=SeoPolicy::buildHreflangSet($candidates,'uk-ua','uk-ua');
expectSeo(count($links)===3&&!in_array('https://other.example/p',array_column($links,'href'),true),'Cross-origin alternate rejected');
echo "SEO pagination and hreflang tests passed\n";
