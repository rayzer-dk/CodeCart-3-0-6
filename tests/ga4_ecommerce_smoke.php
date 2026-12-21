<?php
require_once __DIR__ . '/../upload/system/library/codecart/src/Money.php';
require_once __DIR__ . '/../upload/system/library/codecart/src/CookieConsent.php';
require_once __DIR__ . '/../upload/system/library/codecart/src/Ga4Ecommerce.php';

use CodeCart\Core\Ga4Ecommerce;

final class Ga4ConfigFixture {
    public function __construct(public array $settings = []) {}
    public function get($key) { return $this->settings[$key] ?? null; }
}
final class Ga4RegistryFixture {
    public array $data = [];
    public function get($key) { return $this->data[$key] ?? null; }
    public function set($key, $value) { $this->data[$key] = $value; }
}
function checkGa4($condition, $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}
$r = new Ga4RegistryFixture();
$r->set('config', new Ga4ConfigFixture([
    'analytics_google_status' => 1,
    'analytics_google_mode' => 'native',
    'analytics_google_measurement_id' => 'G-TEST12345',
    'analytics_google_native_store_id' => 2,
    'config_processing_status' => [1,2],
    'config_complete_status' => [5,8],
    'config_fraud_status_id' => 8,
    'config_cookie_consent_status' => 1,
    'config_store_id' => 2
]));
$r->set('request', (object)['cookie' => []]);
checkGa4(Ga4Ecommerce::measurementId($r->get('config')) === 'G-TEST12345', 'Valid native ID');
$r->get('config')->settings['config_store_id'] = 3;
checkGa4(Ga4Ecommerce::measurementId($r->get('config')) === '', 'Inherited store 0/foreign native property is not used');
$r->get('config')->settings['config_store_id'] = 0;
$r->get('config')->settings['analytics_google_native_store_id'] = '0';
checkGa4(Ga4Ecommerce::measurementId($r->get('config')) === 'G-TEST12345', 'Primary store zero explicitly configured');
$r->get('config')->settings['config_store_id'] = 2;
checkGa4(Ga4Ecommerce::measurementId($r->get('config')) === '', 'Primary native setting inherited by secondary fails closed');
$r->get('config')->settings['analytics_google_native_store_id'] = '2';
checkGa4(Ga4Ecommerce::acceptedStatuses($r->get('config')) === [1,2,5], 'Processing/completed incl pending COD, excluding fraud');

checkGa4(!Ga4Ecommerce::consented($r), 'No cookie means no consent');
$r->get('request')->cookie['CCPCONSENT'] = rawurlencode(json_encode(['v'=>1,'a'=>1,'m'=>0]));
checkGa4(Ga4Ecommerce::consented($r), 'Grant analytics consent');
// PHP decodes cookie percent escapes before OpenCart Request cleans the input.
require_once __DIR__ . '/../upload/system/library/request.php';
$_COOKIE = ['CCPCONSENT'=>json_encode(['v'=>1,'a'=>1,'m'=>0,'t'=>123])];
$r->set('request', new Request());
checkGa4(Ga4Ecommerce::consented($r), 'Actual PHP/OpenCart Request cookie must preserve consent');
checkGa4((new CodeCart\Core\CookieConsent($r))->hasDecision(), 'Request-cleaned cookie counts as a decision');
$r->get('request')->cookie['CCPCONSENT'] = rawurlencode(json_encode(['v'=>1,'a'=>0,'m'=>1]));
checkGa4(!Ga4Ecommerce::consented($r), 'Marketing alone is not consent');
foreach (['invalid', json_encode(['v'=>1,'a'=>'false','m'=>0]), json_encode(['v'=>2,'a'=>1,'m'=>1]), ['a'=>1]] as $bad) {
    $r->get('request')->cookie['CCPCONSENT'] = $bad;
    checkGa4(!Ga4Ecommerce::consented($r) && !(new CodeCart\Core\CookieConsent($r))->hasDecision(), 'Malformed consent fails closed');
}
$_COOKIE = ['CCPCONSENT'=>json_encode(['v'=>1,'a'=>0,'m'=>0])];
$r->set('request',new Request());
checkGa4(!Ga4Ecommerce::consented($r) && (new CodeCart\Core\CookieConsent($r))->hasDecision(), 'Actual cleaned revoke cookie');

$r->get('config')->settings['config_cookie_consent_status'] = 0;
checkGa4(Ga4Ecommerce::measurementId($r->get('config')) === '', 'Native tracking must fail closed without consent mechanism');
$r->get('config')->settings['config_cookie_consent_status'] = 1;
$r->get('config')->settings['analytics_google_measurement_id'] = 'G-INVALID"><script>';
checkGa4(Ga4Ecommerce::measurementId($r->get('config')) === '', 'Reject injection');
$r->get('config')->settings['analytics_google_measurement_id'] = 'G-TEST12345';
$r->get('config')->settings['analytics_google_mode'] = 'legacy';
checkGa4(Ga4Ecommerce::measurementId($r->get('config')) === '', 'Legacy cannot also run native');
$r->get('config')->settings['analytics_google_mode'] = 'native';
$r->get('config')->settings['analytics_google_status'] = 0;
checkGa4(Ga4Ecommerce::measurementId($r->get('config')) === '', 'OFF');
$products = [
    ['cart_id'=>1, 'product_id'=>5,'name'=>'Widget', 'price'=>10.0, 'quantity'=>3, 'option'=>[['value'=>'PRIVATE-OPTION']]],
    ['cart_id'=>2, 'product_id'=>6,'name'=>'Other', 'price'=>6.5, 'quantity'=>2]
];
$increases = Ga4Ecommerce::addedProducts([1=>1,2=>2], $products, 5);
checkGa4(count($increases) === 1 && $increases[0]['quantity'] === 2, 'Actual successful quantity delta only');
checkGa4(Ga4Ecommerce::addedProducts([1=>3,2=>2], $products, 5) === [], 'Failed/no change does not create an add event');
$cart = Ga4Ecommerce::event('add_to_cart', $increases, 'DKK', 7.5, 2);
checkGa4($cart['params']['value'] === 150.0 && $cart['params']['items'][0]['price'] === 75.0, 'Cart conversion');
checkGa4(strpos(json_encode($cart), 'PRIVATE-OPTION') === false, 'No user-entered options');
$order = ['store_id'=>2,'order_id'=>123, 'store_url'=>'https://shop.example/', 'order_status_id'=>1,'currency_code'=>'DKK','currency_value'=>7.5, 'email'=>'SECRET@EXAMPLE.COM'];
$totals = [['code'=>'shipping','value'=>3],['code'=>'tax','value'=>4],['code'=>'coupon','value'=>-4],['code'=>'total','value'=>42],['code'=>'voucher','value'=>-7]];
$accepted = Ga4Ecommerce::acceptedStatuses($r->get('config'));
$p = Ga4Ecommerce::purchase($order, $products, $totals, 2, $accepted);
checkGa4($p['params']['value'] === 292.5, 'Merchandise discount and recorded exchange rate');
checkGa4($p['params']['tax'] === 30.0 && $p['params']['shipping'] === 22.5, 'Separate tax and shipping');
checkGa4(strpos(json_encode($p), 'SECRET') === false, 'No customer data');
checkGa4($p['params']['transaction_id'] === Ga4Ecommerce::purchase($order, $products, [], 2, $accepted)['params']['transaction_id'], 'Stable transaction ID');
checkGa4(Ga4Ecommerce::purchase(array_replace($order,['store_id'=>3]), $products, [], 2, $accepted) === [], 'Cross-store order rejected');
checkGa4(Ga4Ecommerce::purchase(array_replace($order,['order_status_id'=>0]), $products, [], 2, $accepted) === [], 'Unconfirmed order not a purchase');
checkGa4(Ga4Ecommerce::purchase(array_replace($order,['order_status_id'=>7]), $products, [], 2, $accepted) === [], 'Canceled/failed positive status not accepted');
checkGa4(Ga4Ecommerce::purchase(array_replace($order,['order_status_id'=>8]), $products, [], 2, $accepted) === [], 'Fraud status excluded even if processing misconfigured');
checkGa4(Ga4Ecommerce::purchase(array_replace($order,['store_url'=>'https://another.example/']), $products, [], 2, $accepted)['params']['transaction_id'] !== $p['params']['transaction_id'], 'Independent installations cannot collide');
// Exercise the real analytics header controller with an unavailable cart.
require_once __DIR__ . '/../upload/system/library/codecart/src/CheckoutRouteResolver.php';
class Controller {
    public function __construct(protected $registry) {}
    public function __get($key) { return $this->registry->get($key); }
}
define('DIR_APPLICATION', __DIR__ . '/../upload/catalog/');
require_once DIR_APPLICATION . 'controller/extension/analytics/google.php';
$r->get('config')->settings['analytics_google_status'] = 1;
$r->get('request')->get['route'] = 'checkout/cart';
$r->set('customer', new class { public function isLogged() { return false; } });
$r->set('cart', new class { public function getProducts() { throw new RuntimeException('DO NOT LOG PRIVATE'); } });
$r->set('log', new class {
    public array $messages = [];
    public function write($message) { $this->messages[] = $message; }
});
$controller = new ControllerExtensionAnalyticsGoogle($r);
$header = $controller->index();
checkGa4(strpos($header,'data-cc-ga4') !== false && strpos($header,'DO NOT LOG') === false, 'Header remains available if analytics cart data unavailable');
checkGa4($r->get('log')->messages === ['GA4 checkout event unavailable.'], 'Sanitized analytics warning only');
$r->get('config')->settings['analytics_google_mode'] = 'legacy';
$r->get('config')->settings['analytics_google_code'] = '&lt;script&gt;legacy();&lt;/script&gt;';
$_COOKIE = ['CCPCONSENT'=>json_encode(['v'=>1,'a'=>1,'m'=>0])];
$r->set('request',new Request());
checkGa4($controller->index() === '<script>legacy();</script>', 'Existing legacy code preserved, no native tag');
// Exercise actual checkout success controller, including its order-id lifecycle.
require_once DIR_APPLICATION . 'controller/checkout/success.php';
$r->get('config')->settings['analytics_google_mode'] = 'native';
$r->set('session',(object)['data'=>['currency'=>'DKK','order_id'=>123]]);
$r->set('customer',new class {
    public function isLogged() { return false; }
    public function getId() { return 0; }
});
$r->set('cart',new class { public function clear() {} });
$r->set('currency',new class {
    public function has($code) { return true; }
    public function getDecimalPlace($code) { return 2; }
});
$r->set('load',new class {
    public function language($route) {}
    public function model($route) {}
    public function controller($route) { return ''; }
    public function view($route,$data) { return 'Rendered checkout success'; }
});
$r->set('language',new class { public function get($key) { return 'Message %s'; } });
$r->set('document',new class {
    public function setTitle($title) {}
    public function setRobots($robots) {}
});
$r->set('url',new class { public function link($route,$query='',$secure=false) { return 'https://shop.example/' . $route; } });
$r->set('response',new class {
    public string $output = '';
    public function setOutput($output) { $this->output=$output; }
});
$r->set('model_checkout_order',new class($order,$products,$totals) {
    public int $calls=0;
    public function __construct(public array $order,public array $products,public array $totals) { $this->order['customer_id']=0; }
    public function getOrder($id) { $this->calls++; return $this->order; }
    public function getOrderProducts($id) { return $this->products; }
    public function getOrderTotals($id) { return $this->totals; }
});
$success = new ControllerCheckoutSuccess($r);
$success->index();
checkGa4($r->get('codecart_ga4_page_events')[0]['params']['transaction_id'] === $p['params']['transaction_id'], 'Actual success controller emits accepted session purchase');
checkGa4(!isset($r->get('session')->data['order_id']), 'Success consumes session order');
$r->set('codecart_ga4_page_events',null);
$success->index();
checkGa4($r->get('codecart_ga4_page_events') === null && $r->get('model_checkout_order')->calls === 1, 'Refresh does not query or re-emit purchase');
$r->get('session')->data['order_id']=124;
$r->get('model_checkout_order')->order['order_status_id']=7;
$success->index();
checkGa4($r->get('codecart_ga4_page_events') === null && $r->get('response')->output==='Rendered checkout success','Failed positive order status does not report purchase or break page');
echo "PASS GA4 consent, native/legacy/OFF, cart delta, order money, transaction identity and PII.\n";
