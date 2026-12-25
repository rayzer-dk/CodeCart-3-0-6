<?php
// Execute the actual analytics hooks with the optional class deliberately unavailable.
$root = $argv[1] ?? dirname(__DIR__);
function check($ok, $message) { if (!$ok) { throw new RuntimeException($message); } }
function section($file, $left, $right) {
    $source = file_get_contents($file);
    $a = strpos($source, $left);
    $b = $a === false ? false : strpos($source, $right, $a);
    if ($a === false || $b === false) { throw new RuntimeException('Missing hook: ' . $file); }
    return substr($source, $a + strlen($left), $b - $a - strlen($left));
}
check(!class_exists('CodeCart\\Core\\Ga4Ecommerce', false), 'GA4 class loaded before missing-file test');
class Controller {
    public $config, $customer, $cart, $registry, $log, $request, $session;
    public function __construct() {
        $this->config = new class { function get($key) { return ['analytics_google_status'=>1,'analytics_google_mode'=>'native','config_customer_price'=>0][$key] ?? null; } };
        $this->customer = new class { function isLogged() {return true;} };
        $this->cart = new class {public $adds=0;public function add(...$args){$this->adds++;}};
        $this->registry = new stdClass();
        $this->log = new class { public $messages=[];function write($m){$this->messages[]=$m;} };
        $this->session = (object)['data'=>['order_id'=>1]];
        $this->request = (object)['post'=>['product_id'=>1],'get'=>[]];
    }
    function run($code) {
        $quantity=1; $option=[]; $recurring_id=0; $product_id=1; $json=[];
        eval($code);
    }
}
$c = new Controller;
$c->run(section($root.'/upload/catalog/controller/product/product.php', "$". "data['footer'] = ".'$this->load->controller(\'common/footer\');', "$". "data['header'] ="));
check($c->log->messages===[], 'Missing optional class must not produce repeated product warnings');
$c->run(section($root.'/upload/catalog/controller/checkout/cart.php','// Compare persisted cart quantities, never merely a click or requested quantity.', "$"."json['success'] ="));
check($c->cart->adds===1, 'Cart addition lost when GA4 unavailable');
$c->run(section($root.'/upload/catalog/controller/checkout/success.php','// Only a confirmed order bound to this session can be measured.', '$this->session->data[\'last_order_id\'] ='));
check($c->log->messages===[], 'No analytics failure should interrupt success page');
define('DIR_APPLICATION',$root.'/upload/catalog/');
require $root.'/upload/catalog/controller/extension/analytics/google.php';
$analytics = new ControllerExtensionAnalyticsGoogle;
check($analytics->index()==='', 'Native analytics must fail closed if GA4 class missing');
echo "PASS missing optional GA4 class: product, cart add, checkout success, native analytics\n";
