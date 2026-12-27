<?php
// Execute the real controller with a minimal store, permissions and Twig view.
$vendor=getenv('CODECART_VENDOR') ?: __DIR__.'/../upload/system/storage/vendor/autoload.php';
require_once $vendor;
define('DIR_SYSTEM',__DIR__.'/../upload/system/');
$fixture=sys_get_temp_dir().'/merchant-admin-'.bin2hex(random_bytes(6));
mkdir($fixture,0700); mkdir($fixture.'/public',0700); mkdir($fixture.'/public/admin',0700); mkdir($fixture.'/private',0700);
define('DIR_APPLICATION',$fixture.'/public/admin/');
define('DIR_STORAGE',$fixture.'/private/');
define('HTTP_CATALOG','https://shop.example/');
define('HTTPS_CATALOG','https://shop.example/');
require_once __DIR__.'/../upload/admin/controller/marketing/merchant_api.php';
#[AllowDynamicProperties] class Controller {}
function check(bool $ok,string $label): void { if (!$ok) { throw new RuntimeException('FAIL '.$label); } }
function clearFixture(string $p): void {
    foreach (glob($p.'/*') ?: [] as $child) { if (is_dir($child) && !is_link($child)) clearFixture($child); else unlink($child); }
    rmdir($p);
}
try {
    $controller=new ControllerMarketingMerchantApi();
    $controller->document=new class { function setTitle($title) {} };
    $controller->user=new class { public bool $modify=true; function hasPermission($type,$route){return $route==='extension/feed/google_base' && ($type==='access' || $this->modify);} };
    $controller->config=new class { function get($key){return ['config_name'=>'<Shop>','config_language'=>'uk-ua','config_currency'=>'UAH'][$key]??null;} };
    $controller->model_setting_store=new class { function getStores(){return [['store_id'=>1,'name'=>'Second','ssl'=>'https://second.example/','url'=>'https://second.example/']];} };
    $controller->model_setting_setting=new class { function getSetting($code,$store){return $code==='feed_google_base'?['feed_google_base_status'=>1,'feed_google_base_currency'=>$store===1?'EUR':'UAH']:['config_currency'=>'UAH'];} };
    $controller->model_localisation_language=new class { function getLanguages(){return ['uk-ua'=>['name'=>'Українська','status'=>1,'url_prefix'=>''],'en-gb'=>['name'=>'English','status'=>1,'url_prefix'=>'en']];} };
    $controller->model_localisation_currency=new class { function getCurrencies(){return ['UAH'=>['status'=>1],'EUR'=>['status'=>1]];} };
    $controller->session=(object)['data'=>['user_token'=>'test-token']];
    $controller->url=new class { function link($route,$args,$secure){return 'index.php?route='.$route.'&amp;'.str_replace('&','&amp;',$args);} };
    $controller->request=(object)['server'=>['REQUEST_METHOD'=>'GET','DOCUMENT_ROOT'=>$fixture.'/public'],'get'=>[],'post'=>[],'files'=>[]];
    $controller->response=new class { public string $output=''; public int $redirectStatus=0; function addHeader($h){} function setOutput($o){$this->output=$o;} function redirect($url,$status){$this->redirectStatus=$status;} };
    $controller->load=new class {
        public array $data=[];
        public string $locale='uk-ua';
        function model($name){}
        function language($route){$_=[]; require __DIR__.'/../upload/admin/language/'.$this->locale.'/'.$route.'.php'; return $_;}
        function controller($route){return '';}
        function view($route,$data){
            $this->data=$data;
            $twig=new Twig\Environment(new Twig\Loader\FilesystemLoader(__DIR__.'/../upload/admin/view/template'),['autoescape'=>false,'strict_variables'=>false]);
            return $twig->render($route.'.twig',$data);
        }
    };
    $controller->index();
    check(str_contains($controller->response->output,'&lt;Shop&gt;'),'store name escaped');
    check(str_contains($controller->response->output,'https://shop.example/index.php?route=extension/feed/google_base&amp;lang=uk-ua'),'native XML link available before API configuration');
    check(substr_count($controller->response->output,'class="ccp-admin-help-icon"')===4 && !str_contains($controller->response->output,'fa-question-circle'),'consistent native field help icons');
    check(str_contains($controller->response->output,'aria-current="page">') && str_contains($controller->response->output,'route=extension/feed/google_base'), 'Google Merchant reciprocal XML tab');
    check(str_contains($controller->response->output,'href="https://merchants.google.com/"') && str_contains($controller->response->output,'href="https://console.cloud.google.com/iam-admin/serviceaccounts"'), 'real Google setup links');
    check(str_contains($controller->response->output,'placeholder="UA"') && preg_match('/<details class="ccp-merchant-setup"[^>]*open>/', $controller->response->output)===1,'unconfigured onboarding open and example label');
    $native = new Twig\Environment(new Twig\Loader\FilesystemLoader(__DIR__.'/../upload/admin/view/template'),['autoescape'=>false,'strict_variables'=>false]);
    $nativeHtml = $native->render('extension/feed/google_base.twig',['action'=>'index.php?route=extension/feed/google_base','merchant_api_url'=>'index.php?route=marketing/merchant_api']);
    check(str_contains($nativeHtml,'href="index.php?route=marketing/merchant_api"') && str_contains($nativeHtml,'aria-current="page"'), 'native feed reciprocal API tab');
    check(!str_contains(file_get_contents(__DIR__.'/../upload/admin/controller/extension/extension/promotion.php'),'marketing/merchant_api'),'no global shortcut in other extension types');
    $sitemapHtml=$native->render('extension/feed/google_sitemap.twig',['language_sitemaps'=>[['name'=>'English','prefix'=>'en','products'=>'https://shop.example/en/sitemap.xml','code'=>'en-gb']]]);
    check(str_contains($sitemapHtml,'class="ccp-sitemap-actions"') && str_contains($sitemapHtml,'flex-wrap:nowrap'),'sitemap action pair kept together');
    if (isset($argv[1])) file_put_contents($argv[1].'/sitemap.html',$sitemapHtml);
    check(!str_contains($nativeHtml,'id="category"') && !str_contains($nativeHtml,"\$('#category').load("),'absent legacy mapping has no automatic AJAX');
    $legacyHtml = $native->render('extension/feed/google_base.twig',['legacy_ready'=>true,'action'=>'index.php?route=extension/feed/google_base','merchant_api_url'=>'index.php?route=marketing/merchant_api']);
    check(str_contains($legacyHtml,'id="category"') && str_contains($legacyHtml,"\$('#category').load("),'existing legacy mapping preserved');

    check(!is_dir($fixture.'/private/merchant-api'),'GET creates no storage');
    check(str_contains($controller->response->output,'id="merchant-cron-full"') && str_contains(html_entity_decode($controller->response->output, ENT_QUOTES | ENT_HTML5),'0 */12 * * * php '),'CRON command visible before first save');
    check(str_contains($controller->response->output,'name="enabled" form="merchant-profile"') && strpos($controller->response->output,'id="merchant-enabled"') < strpos($controller->response->output,'id="merchant-account"'),'profile status at top linked to POST');
    check(str_contains($controller->response->output,'placeholder="123456789"') && str_contains($controller->response->output,'placeholder="987654321"'),'visible ID examples');
    check(str_contains($controller->response->output,'#input-currency') && str_contains($controller->response->output,'English (en-gb) · /en/'),'currency editing in XML and actual language prefixes');
    if (isset($argv[1])) file_put_contents($argv[1].'/initial.html',$controller->response->output);

    check(str_contains($controller->response->output,'value="preview" class="btn btn-default" disabled'),'preview disabled until saved');
    $controller->request->server['REQUEST_METHOD']='POST';
    $post=['csrf'=>$controller->session->data['merchant_api_csrf'],'operation'=>'save','account_id'=>'123','data_source_id'=>'456','feed_label'=>'UA','batch_size'=>'50','enabled'=>'0'];
    $controller->request->post=array_replace($post,['csrf'=>'bad']);
    $controller->index();
    check(!is_dir($fixture.'/private/merchant-api'),'CSRF denied');
    foreach (['201','100x',['200']] as $invalidBatch) {
        $controller->request->post=array_replace($post,['batch_size'=>$invalidBatch]);
        $controller->index();
        check(!is_dir($fixture.'/private/merchant-api'),'invalid batch rejected before profile write');
    }
    $controller->request->post=$post;
    $controller->user->modify=false;
    $controller->index();
    check(!is_dir($fixture.'/private/merchant-api'),'modify permission denied');
    $controller->user->modify=true;
    $controller->index();
    check($controller->response->redirectStatus===303,'POST redirects to prevent replay');
    $controller->request->server['REQUEST_METHOD']='GET';
    $controller->index();
    check($controller->load->data['configured'] && $controller->load->data['profile']['account_id']==='123','valid save persisted');
    check($controller->load->data['profile']['batch_size']===50,'default batch saved');
    foreach (['100','200'] as $limit) {
        $controller->request->server['REQUEST_METHOD']='POST';
        $controller->request->post=array_replace($post,['batch_size'=>$limit]);
        $controller->index();
        $controller->request->server['REQUEST_METHOD']='GET';
        $controller->index();
        check($controller->load->data['profile']['batch_size']===(int)$limit,'batch persisted '.$limit);
    }
    $controller->request->server['REQUEST_METHOD']='POST';
    $controller->request->post=$post;
    $controller->index();
    $controller->request->server['REQUEST_METHOD']='GET';
    $controller->index();

    check(str_contains($controller->response->output,'0 */12 * * *'),'cron rendered');
    check(str_contains($controller->response->output,'value="sync" class="btn btn-success" disabled'),'disabled profile cannot send');
    $controller->request->server['REQUEST_METHOD']='GET';
    $controller->request->get=['store_id'=>'1','locale'=>'en-gb'];
    $controller->index();
    check(!$controller->load->data['configured'],'separate store/language config');
    check($controller->load->data['currency_mismatch'] && $controller->load->data['currency']==='EUR' && $controller->load->data['store_currency']==='UAH','warn when native currency differs from landing-page default');
    check($controller->load->data['language_prefix']==='/en/' && str_contains($controller->response->output,'https://second.example/index.php?route=extension/feed/google_base&amp;lang=en-gb'),'selected native prefix and isolated storefront XML');
    $controller->request->get=[];
    foreach (['en-gb','ru-ru','uk-ua'] as $locale) {
        $controller->load->locale=$locale;
        $controller->index();
        check($controller->load->data['configured'],'profile reload '.$locale);
        check(!str_contains($controller->response->output,'PRIVATE KEY'),'secret never rendered');
        if (isset($argv[1])) file_put_contents($argv[1].'/'.$locale.'.html',$controller->response->output);
    }
    echo "PASS: real controller GET/POST, permissions, CSRF, save/reload, store isolation, cron and localized Twig.\n";
} finally { clearFixture($fixture); }
