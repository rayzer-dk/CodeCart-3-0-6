<?php
$root=dirname(__DIR__).'/upload/';
define('DIR_SYSTEM',$root.'system/');
define('DIR_APPLICATION',$root.'admin/');
define('HTTP_CATALOG','https://shop.example/');
require $root.'system/engine/controller.php';
require $root.'admin/controller/report/seo_diagnostics.php';

final class SeoMockRegistry {
    public function __construct(private array $values) {}
    public function get($key) { return $this->values[$key]??null; }
}
final class SeoMockResponse {
    public $status=200;
    public $output;
    public $headers=[];
    public function setStatusCode($code) { $this->status=$code; }
    public function setOutput($output) { $this->output=$output; }
    public function addHeader($header) { $this->headers[]=$header; }
}
final class SeoMockUser {
    public function __construct(private array $permissions) {}
    public function hasPermission($kind,$route) { return $kind==='access' && in_array($route,$this->permissions,true); }
}
final class SeoMockLoad {
    public $viewData;
    public function language($route) { return []; }
    public function model($route) {}
    public function controller($route) { return $route; }
    public function view($route,$data) { $this->viewData=$data; return $route; }
}
function scenario($get,$post,$permissions,$mfa=false) {
    $request=(object)['get'=>$get,'post'=>$post,'server'=>['REQUEST_METHOD'=>$post?'POST':'GET'],'files'=>[]];
    $response=new SeoMockResponse();
    $load=new SeoMockLoad();
    $registry=new SeoMockRegistry([
        'session'=>(object)['data'=>['user_token'=>'test-token']],
        'request'=>$request,'user'=>new SeoMockUser($permissions),'response'=>$response,'load'=>$load,
        'codecart_mfa_pending'=>$mfa,
        'document'=>new class { public function setTitle($title) {} },
        'language'=>new class { public function get($key) { return $key; } },
        'config'=>new class { public function get($key) { return 'Main'; } },
        'model_setting_store'=>new class { public function getStores() { return [['store_id'=>3,'name'=>'Additional','url'=>'https://sub.example/','ssl'=>'']]; } },
        'url'=>new class { public function link($route,$query,$secure) { return 'index.php?route='.$route.'&amp;'.str_replace('&','&amp;',$query); } }
    ]);
    (new ControllerReportSeoDiagnostics($registry))->index();
    return [$response,$load->viewData];
}
function verify($ok,$msg) {
    if (!$ok) { fwrite(STDERR,"FAIL $msg\n"); exit(1); }
    echo "PASS $msg\n";
}
[$r,$d]=scenario(['user_token'=>'bad'],[],['design/seo_url']);
verify($r->status===403 && $d===null,'bad token rejected');
[$r,$d]=scenario(['user_token'=>'test-token'],[],[]);
verify($r->status===403 && $d===null,'access rejected');
[$r,$d]=scenario(['user_token'=>'test-token'],[],['design/seo_url'],true);
verify($r->status===403 && $d===null,'pending MFA rejected');
[$r,$d]=scenario(['user_token'=>'test-token','store_id'=>'99'],[],['design/seo_url']);
verify($r->status===400 && $d===null,'unknown store rejected');
[$r,$d]=scenario(['user_token'=>'test-token','store_id'=>'3'],[],['design/seo_url','report/online','catalog/product']);
verify($r->status===200 && in_array('Cache-Control: no-store',$r->headers,true),'normal read-only dashboard');
verify($d['store_id']===3 && $d['base']==='https://sub.example/' && str_contains($d['links']['text_lost_urls'],'user_token=test-token&store_id=3'),'selected store and preserved token');
verify(isset($d['links']['text_products']) && !isset($d['links']['text_relations'],$d['links']['text_sitemap']),'per-link permission filter');
[$r,$d]=scenario(['user_token'=>'test-token'],['store_id'=>'3','operation'=>'compare'],['design/seo_url']);
verify($d['error_warning']==='error_scope' && !$d['result'],'explicit scope confirmation required');
[$r,$d]=scenario(['user_token'=>'test-token'],['store_id'=>'3','operation'=>'compare','confirm_scope'=>'1'],['design/seo_url']);
verify($d['error_warning']==='error_file' && !$d['result'],'missing upload fails closed');
echo "SEO diagnostics controller fixture complete.\n";
