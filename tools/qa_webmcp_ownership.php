<?php
$root=dirname(__DIR__);
define('CODECART_PACKAGE_BUILD', 'test');
$missingLanguage = in_array('--missing-language', $argv, true);
define('DIR_LANGUAGE', $missingLanguage ? $root.'/build/qa-webmcp-missing-language/' : $root.'/upload/catalog/language/');
function codecart_is_https(array $server): bool { return !empty($server['HTTPS']); }
class Controller {
    public function __construct(private array $registry) {}
    public function __get($key) { return $this->registry[$key] ?? throw new RuntimeException('Unexpected service: '.$key); }
}
class WebMcpConfig {
    public function __construct(private array $settings) {}
    public function get($key) { return $this->settings[$key] ?? null; }
}
require $root.'/upload/catalog/controller/startup/codecart_ai_ready.php';
function scenario(array $overrides=[], array $get=['route'=>'common/home'], string $method='GET', bool $secure=true): array {
    $settings=array_replace(['codecart_webmcp_status'=>1,'config_store_id'=>0,'module_codecart_ai_ready_pro_status'=>1,'module_codecart_ai_ready_pro_webmcp_frontend_status'=>1,'codecart_webmcp_origin_trial'=>'valid-test-token'], $overrides);
    $document=new class { public array $scripts=[]; public function addScript($script,$position) { $this->scripts[]=[$script,$position]; } };
    $response=new class { public array $headers=[]; public function addHeader($header) { $this->headers[]=$header; } };
    $url=new class { public function link($route,$args,$secure) { return 'https://shop.example/index.php?route='.$route.($args !== '' ? '&amp;'.$args : ''); } };
    (new ControllerStartupCodeCartAiReady(['config'=>new WebMcpConfig($settings),'request'=>(object)['get'=>$get,'server'=>['REQUEST_METHOD'=>$method,'HTTPS'=>$secure]],'response'=>$response,'document'=>$document,'url'=>$url,'session'=>(object)['data'=>['language'=>$settings['test_language'] ?? 'en-gb']]]))->index();
    return [$response->headers, array_column($document->scripts,0)];
}
function verify($condition, string $message): void { if (!$condition) throw new RuntimeException($message); }
if ($missingLanguage) {
    [$headers,$scripts]=scenario(['test_language'=>'uk-ua']);
    verify(count($headers)===1 && count($scripts)===1 && str_contains($scripts[0],'webmcp-forms.js') && !str_contains($scripts[0],'labels='), 'Missing locale resource must retain browser fallback');
    echo "PASS: missing locale resource uses browser default labels\n";
    exit(0);
}
[$headers,$scripts]=scenario();
verify($headers===['Origin-Trial: valid-test-token'] && count($scripts)===1 && str_contains($scripts[0],'webmcp-forms.js'), 'Active module must retain trial and forms without second catalog tool');
[$headers,$scripts]=scenario(['module_codecart_ai_ready_pro_status'=>0]);
verify(count($headers)===1 && count($scripts)===2 && str_contains($scripts[1],'webmcp.js?endpoint='), 'Core fallback missing');
foreach ([scenario(['codecart_webmcp_status'=>0]),scenario(['config_store_id'=>1]),scenario([],['route'=>'checkout/checkout']),scenario([],['route'=>'account/login']),scenario([],['route'=>'product/search'],'POST')] as $result) verify($result===[[],[]], 'Disabled/private/non-GET context exposed tools');
[$headers,$scripts]=scenario(['codecart_webmcp_origin_trial'=>"invalid\r\nheader"]);
verify($headers===[] && count($scripts)===1,'Invalid token emitted');
[$headers,$scripts]=scenario([],['route'=>'product/search'],'GET',false);
verify($headers===[] && count($scripts)===1,'Insecure response emitted trial token');
[$headers,$scripts]=scenario([],['route'=>'product/category','path'=>'1_2','sort'=>'pd.name','order'=>'ASC','limit'=>'20','filter'=>'3','secret'=>'ignore']);
parse_str(parse_url($scripts[0],PHP_URL_QUERY),$query);
verify($query['uniSearch']==='https://shop.example/index.php?route=product/search','Wrong public UniShop search route');
verify($query['uniFilter']==='https://shop.example/index.php?route=product/category&path=1_2&sort=pd.name&order=ASC&limit=20','Wrong public UniShop category route');
[$headers,$scripts]=scenario([],['route'=>'product/category','path'=>['bad']]);
verify(!str_contains($scripts[0],'uniFilter='),'Invalid path exposed');
$dictionary=require DIR_LANGUAGE.'codecart_webmcp_forms.php';
foreach (['uk-ua'=>'uk','ru-ru'=>'ru','da-dk'=>'da','pl-pl'=>'en'] as $language=>$expected) {
    [$headers,$scripts]=scenario(['test_language'=>$language]);
    parse_str(parse_url($scripts[0],PHP_URL_QUERY),$query);
    verify(json_decode(base64_decode($query['labels'],true),true,512,JSON_THROW_ON_ERROR)===$dictionary[$expected], 'Incorrect storefront locale: '.$language);
}
$js=file_get_contents($root.'/upload/catalog/view/javascript/codecart/webmcp.js');
verify(str_contains($js,'window.toolManager') && str_contains($js,'document.modelContext') && str_contains($js,'naturalLanguageProperties') && str_contains($js,'outputSchema') && str_contains($js,'__CodeCartCoreWebMCPRegistration') && !str_contains($js,'navigator.modelContext'),'Registration contract changed');
echo "PASS: module ownership, trial header, public forms, core fallback and route guards\n";
