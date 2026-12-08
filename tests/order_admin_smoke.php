<?php
define('DB_PREFIX', 'oc_');
require dirname(__DIR__) . '/upload/system/library/codecart/src/OrderAdminSearch.php';
function checkOrder($ok,$why) { if (!$ok) { throw new RuntimeException($why); } }
class FakeOrderDb { public function escape($v) { return addslashes((string)$v); } }
$db=new FakeOrderDb();
$forCustomer = \CodeCart\Core\OrderAdminSearch::where($db, array('filter_customer_id' => '42'));
checkOrder($forCustomer === " AND o.customer_id = '42'", 'customer shortcut restricts orders by exact account ID');
checkOrder(\CodeCart\Core\OrderAdminSearch::where($db, array('filter_customer_id' => '')) === '', 'no account filter in ordinary order views');
foreach (array('0', '-1', '42x', '2147483648', array('42')) as $invalidId) {
    checkOrder(\CodeCart\Core\OrderAdminSearch::where($db, array('filter_customer_id' => $invalidId)) === ' AND 1 = 0',
        'invalid account IDs must not fall through to unfiltered orders or guests');
}
$filters=array('filter_phone'=>'+38 (095) 899-39-86','filter_email'=>'Test@example.com',
 'filter_product'=>'FTH-105','filter_total_min'=>'100,50','filter_total_max'=>'200.75',
 'filter_payment_method'=>"Credit's card",'filter_shipping_method'=>'Nova Poshta');
$sql=\CodeCart\Core\OrderAdminSearch::where($db,$filters);
$rank=\CodeCart\Core\OrderAdminSearch::ranking($db,$filters);
checkOrder(\CodeCart\Core\OrderAdminSearch::digits($filters['filter_phone'])==='380958993986','phone digits');
checkOrder(strpos($sql,"o.total >= '100.50'")!==false && strpos($sql,"o.total <= '200.75'")!==false,'range');
checkOrder(strpos($sql,'AND EXISTS (SELECT 1')!==false && strpos($sql,'op.order_id = o.order_id')!==false,'item filter');
checkOrder(strpos($sql,'LOWER(op.sku)')!==false,'historical order SKU');
checkOrder(strpos($sql,'CHAR(10)')!==false && strpos($sql,"\u{2011}")!==false,'phone separators');
checkOrder(strpos($rank,'THEN 0')!==false && strpos($rank,'THEN 1')!==false && strpos($rank,'THEN 3')!==false,'rank');
$fuzzySql = \CodeCart\Core\OrderAdminSearch::where($db,array('filter_phone'=>'0958993986'));
checkOrder(strpos($fuzzySql,"LIKE '958_93986'")!==false,'one wrong digit');
checkOrder(strpos($fuzzySql,"RIGHT(")!==false,'bounded national suffix');
checkOrder(strpos(\CodeCart\Core\OrderAdminSearch::where($db,array('filter_phone'=>'1234')), " LIKE '")===false,'no fuzzy for short terms');
checkOrder(\CodeCart\Core\OrderAdminSearch::amount('abc')==='','invalid numeric');
checkOrder(strpos(\CodeCart\Core\OrderAdminSearch::where($db,array('filter_total'=>'315')),"o.total >= '315'")!==false,'old exact amount');
checkOrder(strpos(\CodeCart\Core\OrderAdminSearch::where($db,array()),'telephone')===false,'no normal-list phone work');
$codeSql = \CodeCart\Core\OrderAdminSearch::where($db, array(
    'filter_shipping_method' => 'code:flat',
    'filter_payment_method' => 'code:cod'
));
checkOrder(strpos($codeSql, "o.shipping_code = 'flat'") !== false, 'shipping filter uses stored code');
checkOrder(strpos($codeSql, "o.payment_code = 'cod'") !== false, 'payment filter uses stored code');
$labelSql = \CodeCart\Core\OrderAdminSearch::where($db, array('filter_shipping_method' => 'name:Delivery'));
checkOrder(strpos($labelSql, "o.shipping_method = 'Delivery'") !== false, 'historical delivery title remains filterable');
$invalidSql = \CodeCart\Core\OrderAdminSearch::where($db, array('filter_payment_method' => 'code:x\' OR 1=1'));
checkOrder(strpos($invalidSql, 'AND 1 = 0') !== false, 'invalid method code is rejected');
$root = dirname(__DIR__) . '/upload/';
$list = file_get_contents($root . 'admin/view/template/sale/order_list.twig');
$ctrl = file_get_contents($root . 'admin/controller/sale/order.php');
$help = file_get_contents($root . 'admin/view/javascript/codecart-help-tooltips.js');
checkOrder(strpos($list, 'id="input-filter-shipping"') !== false && strpos($list, 'id="input-filter-payment"') !== false, 'shipping/payment filter selects exist');
checkOrder(strpos($ctrl, "getOrderMethodFilterChoices('shipping')") !== false && strpos($ctrl, "getOrderMethodFilterChoices('payment')") !== false, 'installed payment and shipping choices are populated');
checkOrder(strpos($ctrl, "getInstalled(\$type)") !== false, 'enabled installed extensions are consulted');
checkOrder(strpos($list, 'id="input-date-added"') === false && strpos($list, 'id="input-date-modified"') === false, 'obsolete date filters are removed');
checkOrder(strpos($list, 'filter_date_start') !== false && strpos($list, 'filter_date_end') !== false, 'date range remains available for CSV export');
checkOrder(strpos($list, 'ccp-order-preview-item') !== false && strpos($list, "var head = \$('<tr>');") === false, 'preview renders without a header row');
checkOrder(strpos($list, 'ccp-order-telephone') !== false && strpos($list, 'column_telephone') !== false, 'Orders must display customer telephone');
checkOrder(strpos($list, 'fa-solid fa-angle-down') !== false, 'order preview should show down arrow when collapsed');
checkOrder(strpos($list, "removeClass('fa-angle-down').addClass('fa-angle-up')") !== false, 'order preview should show up arrow when expanded');
checkOrder(strpos($list, "removeClass('fa-angle-up').addClass('fa-angle-down')") !== false, 'order preview should restore down arrow when closed');
checkOrder(strpos($list, 'name="filter_date_start"') !== false && strpos($list, 'name="filter_date_end"') !== false, 'order created date range must be retained');
$dateSql = \CodeCart\Core\OrderAdminSearch::where($db, array('filter_date_start'=>'2026-11-01','filter_date_end'=>'2026-11-20'));
checkOrder(strpos($dateSql, "o.date_added >= '2026-11-01 00:00:00'") !== false && strpos($dateSql, "o.date_added < DATE_ADD('2026-11-20 00:00:00', INTERVAL 1 DAY)") !== false, 'date range filters order creation date inclusively');

checkOrder(strpos($list, 'gap:6px') !== false && strpos($list, 'width:35px!important') !== false, 'order action buttons have 35px dimensions and spacing');
checkOrder(strpos($list, 'ccp-filter-help') !== false && strpos($help, 'fa-circle-question') !== false, 'help is presented as accessible question icons');
checkOrder(strpos($list, '#filter-order .panel-body::before,#filter-order .panel-body::after{content:none!important;display:none!important}') !== false, 'Bootstrap panel clearfix must not consume the first order filter grid column');
checkOrder(strpos($list, 'id="input-order-id"') !== false && strpos($list, 'name="filter_order_id"') !== false, 'Order ID input must appear first in filter grid');
echo "PASS: order filters, phone normalization, inclusive sums and ranking.\n";

// Exercise the native BlackBox transport without any live requests.
require __DIR__ . '/blackbox_client_smoke.php';
