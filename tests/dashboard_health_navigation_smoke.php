<?php
$root = dirname(__DIR__) . '/upload/';
define('DB_PREFIX', 'oc_');
define('DB_DATABASE', 'test');
define('DIR_SYSTEM', $root . 'system/');
define('DIR_CATALOG', $root . 'catalog/');
define('DIR_STORAGE', $root . 'system/storage/');
require $root . 'system/engine/registry.php';
require $root . 'system/engine/model.php';
require $root . 'system/engine/controller.php';
require $root . 'system/library/config.php';
require $root . 'system/library/url.php';
require $root . 'system/library/codecart/src/DashboardHealth.php';
require $root . 'system/library/codecart/src/DatabaseModernizer.php';
require $root . 'system/library/codecart/src/SchemaRegistry.php';
require $root . 'system/library/codecart/src/LanguagePrefixConflict.php';
require $root . 'system/library/codecart/src/OrderAdminSearch.php';
require $root . 'admin/model/catalog/product.php';
require $root . 'admin/model/sale/order.php';
require $root . 'admin/controller/extension/dashboard/codecart_health.php';

function checkHealthNavigation(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function dashboardLinkFilters(array $items, string $code): array {
    $items = array_column($items, 'href', 'code');
    $url = $items[$code] ?? '';
    if (!$url) {
        return array();
    }
    parse_str(parse_url(html_entity_decode($url, ENT_QUOTES, 'UTF-8'), PHP_URL_QUERY), $filters);
    unset($filters['user_token']);
    return $filters;
}

$registry = new Registry();
$config = new Config();
$config->set('config_language_id', 3);
$config->set('config_order_status_id', 7);
$config->set('dashboard_codecart_health_low_stock_limit', 0);
$registry->set('config', $config);
$registry->set('session', (object)array('data'=>array('user_token'=>'test')));
$registry->set('request', (object)array('get'=>array('section'=>'commerce')));
$registry->set('user', new class {
    public $deny = '';
    public function hasPermission($permission, $route): bool { return $permission === 'access' && $route !== $this->deny; }
});
$registry->set('language', new class {
    public function get($key): string {
        return str_starts_with($key, 'attention_') && str_ends_with($key, '_detail') ? '%s' : $key;
    }
});
$registry->set('currency', new class {
    public function format($value, $currency): string { return (string)$value; }
});
$registry->set('url', new Url('https://shop.example.test/admin/'));
$registry->set('load', new class($registry) {
    private $registry;
    public function __construct($registry) { $this->registry = $registry; }
    public function language($route): void {}
    public function model($route): void {
        $class = 'Model' . str_replace(' ', '', ucwords(str_replace('/', ' ', $route)));
        $this->registry->set('model_' . str_replace('/', '_', $route), new $class($this->registry));
    }
    public function view($route, $data): array { return $data; }
});
$registry->set('response', new class {
    public $output;
    public function setOutput($output): void { $this->output = $output; }
});
$registry->set('log', new class {
    public function write($message): void { throw new RuntimeException($message); }
});
$db = new class {
    public $queries = array();
    public function escape($value): string { return addslashes($value); }
    public function query($sql): object {
        $this->queries[] = $sql;
        return (object)array('num_rows'=>0, 'row'=>array('total'=>'2'), 'rows'=>array());
    }
};
$registry->set('db', $db);
$controller = new ControllerExtensionDashboardCodeCartHealth($registry);
$controller->section();
$items = $registry->get('response')->output['items'];
$productFilters = dashboardLinkFilters($items, 'low_stock');
$orderFilters = dashboardLinkFilters($items, 'pending');
checkHealthNavigation($productFilters === array('route'=>'catalog/product', 'filter_status'=>'1', 'filter_quantity_max'=>'0'), 'Threshold zero must open only enabled products at or below zero stock.');
checkHealthNavigation($orderFilters === array('route'=>'sale/order', 'filter_order_status_id'=>'7', 'filter_older_than_day'=>'1'), 'Pending must open the configured status with the exact age filter.');

$products = new ModelCatalogProduct($registry);
$orders = new ModelSaleOrder($registry);
$dashboardQueries = $db->queries;
$db->queries = array();
$products->getTotalProducts($productFilters);
$orders->getTotalOrders($orderFilters);
$orders->getOrders($orderFilters);
$orders->getOrdersForExport($orderFilters);
checkHealthNavigation(in_array($db->queries[0], $dashboardQueries, true), 'Dashboard stock count must use the destination model and same filters.');
checkHealthNavigation(in_array($db->queries[1], $dashboardQueries, true), 'Dashboard pending count must use the destination model and same filters.');
foreach (array_slice($db->queries, 1) as $query) {
    checkHealthNavigation(str_contains($query, "o.order_status_id = '7'") && str_contains($query, 'o.date_added < DATE_SUB(NOW(), INTERVAL 24 HOUR)'), 'Orders count, list and CSV use the same strict age and configured status.');
}

$request = $registry->get('request');
$request->get['section'] = 'attention';
$controller->section();
$schemaQuery = array_filter($db->queries, static function ($sql) { return str_contains($sql, 'information_schema.COLUMNS c') && str_contains($sql, 'NOT ' . \CodeCart\Core\DatabaseModernizer::intentionalAsciiKeyCondition()); });
checkHealthNavigation((bool)$schemaQuery, 'Dashboard attention must apply the same intentional ASCII key predicate as database diagnostics.');
$notices = array();
foreach ($registry->get('response')->output['items'] as $item) {
    $notices[] = array('code'=>$item['title'], 'href'=>$item['href']);
}
checkHealthNavigation(dashboardLinkFilters($notices, 'attention_low_stock') === $productFilters, 'Attention stock alert uses the same destination as Commerce.');
checkHealthNavigation(dashboardLinkFilters($notices, 'attention_pending_orders') === $orderFilters, 'Attention pending alert uses the same destination as Commerce.');

$request->get['section'] = 'commerce';
$registry->get('user')->deny = 'catalog/product';
$controller->section();
$items = $registry->get('response')->output['items'];
checkHealthNavigation(dashboardLinkFilters($items, 'low_stock') === array(), 'A user without catalog access must not get a catalog link.');
$config->set('config_order_status_id', 0);
$controller->section();
$items = $registry->get('response')->output['items'];
checkHealthNavigation(dashboardLinkFilters($items, 'pending') === array(), 'Missing pending configuration must not link to status zero or all orders.');
// Navigation opens the exact setting, not a generic page, and respects access.
$registry->get('user')->deny = '';
$linksMethod = new ReflectionMethod($controller, 'links');
$systemLink = new ReflectionMethod($controller, 'systemLink');
$links = $linksMethod->invoke($controller);
$cache = html_entity_decode($systemLink->invoke($controller, 'cache', $links), ENT_QUOTES, 'UTF-8');
$mail = html_entity_decode($systemLink->invoke($controller, 'mail', $links), ENT_QUOTES, 'UTF-8');
checkHealthNavigation(str_contains($cache, 'tab=server#input-cache-engine'), 'Cache card must open the cache setting.');
checkHealthNavigation(str_contains($mail, 'tab=mail#input-mail-engine'), 'Mail card must open the mail setting.');
checkHealthNavigation($systemLink->invoke($controller, 'opcache', $links) === $links['runtime'], 'OPcache card must open runtime diagnostics.');
$registry->get('user')->deny = 'setting/setting';
checkHealthNavigation($systemLink->invoke($controller, 'cache', $links) === '' && $systemLink->invoke($controller, 'mail', $links) === '', 'Denied settings must not be linked.');
$registry->get('user')->deny = 'tool/codecart_core';
checkHealthNavigation($systemLink->invoke($controller, 'database', $links) === '' && $systemLink->invoke($controller, 'php', $links) === '', 'Denied diagnostics must not be linked.');
echo "PASS: dashboard links, model count/list/export filter parity, and unavailable destinations.\n";
