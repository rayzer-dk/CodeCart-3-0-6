<?php
declare(strict_types=1);
$root = dirname(__DIR__);
require $root . '/upload/system/engine/controller.php';
require $root . '/upload/system/engine/registry.php';
require $root . '/upload/catalog/controller/checkout/cart.php';
$cart = new class {
    public $products = array();
    public function getProducts() { return $this->products; }
};
$registry = new Registry();
$registry->set('cart', $cart);
$controller = new ControllerCheckoutCart($registry);
$validate = new ReflectionMethod($controller, 'minimumQuantitiesValid');
$quantities = new ReflectionMethod($controller, 'getProductQuantities');
function checkMinimum($condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}
checkMinimum($validate->invoke($controller) === true, 'empty cart');
$cart->products = array(
    array('product_id' => '5', 'quantity' => '2', 'minimum' => '5', 'option' => array('red')),
    array('product_id' => 5, 'quantity' => 3, 'minimum' => 5, 'option' => array('blue')),
    array('product_id' => 9, 'quantity' => 1, 'minimum' => 1, 'option' => array())
);
checkMinimum($quantities->invoke($controller, $cart->products) === array(5 => 5, 9 => 1), 'quantity by product across options and scalar types');
checkMinimum($validate->invoke($controller) === true, 'combined minimum satisfied');
$cart->products[1]['quantity'] = 2;
checkMinimum($validate->invoke($controller) === false, 'combined minimum not satisfied');
$cart->products[1]['quantity'] = 3;
$cart->products[2]['minimum'] = 2;
checkMinimum($validate->invoke($controller) === false, 'unrelated product is not counted');
$cart->products = array();
for ($i = 1; $i <= 1000; $i++) {
    $cart->products[] = array('product_id' => $i, 'quantity' => 1, 'minimum' => 2);
    $cart->products[] = array('product_id' => $i, 'quantity' => 1, 'minimum' => 2);
}
checkMinimum($validate->invoke($controller) === true && count($quantities->invoke($controller, $cart->products)) === 1000, 'large cart with multiple options');
echo "Cart minimum quantity smoke PASS\n";
