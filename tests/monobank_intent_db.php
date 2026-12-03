<?php
/** Isolated CI DB and deterministic mock bank, no real payments. */
define('DB_PREFIX','qa_mono_');
define('DB_DATABASE','codecart');
$root=dirname(__DIR__);
require $root.'/upload/system/library/db/mysqli.php';
require $root.'/upload/system/engine/registry.php';
foreach (array('InvoiceGateway','Schema','PaymentService') as $class) require $root.'/bonus-source/monobank_payment/upload/system/extension/monobank_payment/src/'.$class.'.php';
use CodeCart\Extension\MonobankPayment\InvoiceGateway;
use CodeCart\Extension\MonobankPayment\PaymentService;
use CodeCart\Extension\MonobankPayment\Schema;
$db=new \DB\MySQLi('127.0.0.1','root','root','codecart',3306);
Schema::ensure($db);
$registry=new Registry();
$registry->set('db',$db);
$registry->set('config',new class { public function get($key) { return null; } });
$gateway=new class implements InvoiceGateway {
    public $calls=0;
    public $mode='timeout';
    public $reference='';
    public $status='failure';
    public $statementRows=array();
    public function createInvoice(array $payload): array {
        $this->calls++; $this->reference=$payload['merchantPaymInfo']['reference'];
        if ($this->mode==='timeout') throw new RuntimeException('fixture uncertain');
        if ($this->mode==='reject') throw new RuntimeException('fixture invalid',400);
        return array('invoiceId'=>'fixture-'.$this->calls,'pageUrl'=>'https://example.test/pay');
    }
    public function invoiceStatus(string $invoiceId): array {
        return array('invoiceId'=>$invoiceId,'status'=>$this->status,'reference'=>$this->reference,'amount'=>1000,'ccy'=>980,'modifiedDate'=>'2026-12-03T12:00:00Z');
    }
    public function statement(int $from,int $to): array { return array('list'=>$this->statementRows); }
    public function publicKey(): string { return ''; }
};
$service=new PaymentService($registry,$gateway);
$check=static function($ok,$why){if(!$ok)throw new RuntimeException($why);};
$order=array('order_id'=>1,'total'=>10,'currency_code'=>'UAH','currency_value'=>1,'date_added'=>'2026-12-03 10:00:00');
$pay=static fn($order)=>$service->createInvoice($order,'https://example.test','https://example.test/hook');
try {
    for ($i=0;$i<2;$i++) {
        try {$pay($order);throw new LogicException('Expected unknown state');}
        catch (RuntimeException $e) {$check($e->getCode()===409,'unknown must block new create');}
    }
    $check($gateway->calls===1,'one bank POST after timeout and repeat');
    $row=$db->query("SELECT * FROM qa_mono_monobank_modern_invoice WHERE order_id=1")->row;
    $check($row['status']==='unknown','intent persisted before failed request');
    $db->query("UPDATE qa_mono_monobank_modern_invoice SET date_modified=DATE_SUB(NOW(),INTERVAL 61 SECOND) WHERE order_id=1");
    try {$pay($order);throw new LogicException('Expected unresolved empty statement');}
    catch (RuntimeException $e) {$check($e->getCode()===409,'empty statement must not permit retry');}
    $check($gateway->calls===1,'empty statement does not create invoice');
    $event=array('invoiceId'=>'fixture-recovered','status'=>'failure','reference'=>$row['reference'],'amount'=>1000,'ccy'=>980,'modifiedDate'=>'2026-12-03T12:00:00Z');
    $check($service->processWebhook($event)['handled'],'verified-event mapping by reference');
    $gateway->mode='ok';
    $new=$pay($order);
    $check($new['invoiceId']==='fixture-2','confirmed terminal failure permits a new attempt');
    $check((int)$db->query("SELECT COUNT(*) AS total FROM qa_mono_monobank_modern_invoice WHERE order_id=1")->row['total']===2,'prior invoice mapping retained');
    $check($pay($order)['reused'],'active invoice reused');
    $unmatched=array('invoiceId'=>'unmatched','status'=>'success','reference'=>'unknown','amount'=>1000,'ccy'=>980,'modifiedDate'=>'2026-12-03T12:00:00Z');
    $check($service->processWebhook($unmatched)['retained'],'unmatched notification retained');
    $service->processWebhook($unmatched);
    $check((int)$db->query("SELECT COUNT(*) AS total FROM qa_mono_monobank_modern_webhook_pending")->row['total']===1,'unmatched replay deduplicated');
    $gateway->mode='timeout';
    $order['order_id']=2;
    try {$pay($order);throw new LogicException('Expected uncertainty');} catch (RuntimeException $e) {$check($e->getCode()===409,'second unknown intent');}
    $db->query("UPDATE qa_mono_monobank_modern_invoice SET date_modified=DATE_SUB(NOW(),INTERVAL 61 SECOND) WHERE order_id=2");
    $gateway->statementRows=array(array('invoiceId'=>'statement-match','reference'=>$gateway->reference,'amount'=>1000,'ccy'=>980));
    $gateway->status='success';
    $result=$pay($order);
    $check(($result['reconciliation']['status'] ?? '')==='success','positive statement match verified by invoice status');
    $check($gateway->calls===3,'reconciliation does not create another invoice');
    echo "PASS: Monobank durable intent, unknown retry, statement reconciliation, attempt history and unmatched events\n";
} finally {
    $db->query("DROP TABLE IF EXISTS qa_mono_monobank_modern_webhook_pending");
    $db->query("DROP TABLE IF EXISTS qa_mono_monobank_modern_invoice");
}
