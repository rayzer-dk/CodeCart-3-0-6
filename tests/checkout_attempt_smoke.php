<?php
require dirname(__DIR__) . '/upload/system/library/codecart/src/CheckoutAttempt.php';
require dirname(__DIR__) . '/upload/system/library/codecart/src/Idempotency.php';
use CodeCart\Core\CheckoutAttempt;
use CodeCart\Core\Idempotency;
function checkAttempt($ok, $why) { if (!$ok) throw new RuntimeException($why); }
$order = array('store_id'=>1,'total'=>100,'vouchers'=>array(array('code'=>'generated-a','amount'=>10)));
$first = CheckoutAttempt::context('session',array(array('cart_id'=>15)),array('voucher-a'=>array()),$order);
$order['vouchers'][0]['code']='generated-b';
$repeat = CheckoutAttempt::context('session',array(array('cart_id'=>15)),array('voucher-a'=>array()),$order);
checkAttempt($first === $repeat, 'identical repeat including regenerated voucher code');
checkAttempt($first['key'] !== CheckoutAttempt::context('session',array(array('cart_id'=>16)),array('voucher-a'=>array()),$order)['key'], 'new cart after completion');
checkAttempt($first['key'] !== CheckoutAttempt::context('session',array(array('cart_id'=>15)),array('voucher-b'=>array()),$order)['key'], 'new gift voucher');
$order['total']=110;
checkAttempt($first['key'] !== CheckoutAttempt::context('session',array(array('cart_id'=>15)),array('voucher-a'=>array()),$order)['key'], 'changed payload');
define('DB_PREFIX','qa_');
$db = new class {
    public $expired = 0;
    public function escape($s) { return addslashes($s); }
    public function query($sql) {
        if (str_starts_with($sql,'INSERT')) throw new RuntimeException('duplicate');
        return (object)array('num_rows'=>1,'row'=>array('status'=>'completed','fingerprint'=>'','result'=>'{"order_id":42}','attempt_count'=>1,'expired'=>$this->expired));
    }
};
$registry = new class($db) { public function __construct(private $db) {} public function get($key) { return $this->db; } };
$guard = new Idempotency($registry);
checkAttempt($guard->begin('checkout.order','test')['result']['order_id']===42, 'live result');
$db->expired=1;
$state=$guard->begin('checkout.order','test');
checkAttempt($state['status']==='expired' && !$state['acquired'] && $state['result']===null,'expired result not returned');
echo "PASS checkout generation, voucher retries and expired results\n";
