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
    'config_cookie_consent_status' => 1,
    'config_store_id' => 2
]));
$r->set('request', (object)['cookie' => []]);
checkGa4(Ga4Ecommerce::measurementId($r->get('config')) === 'G-TEST12345', 'Valid native ID');
checkGa4(!Ga4Ecommerce::consented($r), 'No cookie means no consent');
$r->get('request')->cookie['CCPCONSENT'] = rawurlencode(json_encode(['v'=>1,'a'=>1,'m'=>0]));
checkGa4(Ga4Ecommerce::consented($r), 'Grant analytics consent');
$r->get('request')->cookie['CCPCONSENT'] = rawurlencode(json_encode(['v'=>1,'a'=>0,'m'=>1]));
checkGa4(!Ga4Ecommerce::consented($r), 'Marketing alone is not consent');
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
$p = Ga4Ecommerce::purchase($order, $products, $totals, 2);
checkGa4($p['params']['value'] === 292.5, 'Merchandise discount and recorded exchange rate');
checkGa4($p['params']['tax'] === 30.0 && $p['params']['shipping'] === 22.5, 'Separate tax and shipping');
checkGa4(strpos(json_encode($p), 'SECRET') === false, 'No customer data');
checkGa4($p['params']['transaction_id'] === Ga4Ecommerce::purchase($order, $products, [], 2)['params']['transaction_id'], 'Stable transaction ID');
checkGa4(Ga4Ecommerce::purchase(array_replace($order,['store_id'=>3]), $products, [], 2) === [], 'Cross-store order rejected');
checkGa4(Ga4Ecommerce::purchase(array_replace($order,['order_status_id'=>0]), $products, [], 2) === [], 'Unconfirmed order not a purchase');
checkGa4(Ga4Ecommerce::purchase(array_replace($order,['store_url'=>'https://another.example/']), $products, [], 2)['params']['transaction_id'] !== $p['params']['transaction_id'], 'Independent installations cannot collide');
echo "PASS GA4 consent, native/legacy/OFF, cart delta, order money, transaction identity and PII.\n";
