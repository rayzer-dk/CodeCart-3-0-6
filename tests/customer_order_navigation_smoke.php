<?php
$root = dirname(__DIR__) . '/upload/';
require $root . 'system/engine/registry.php';
require $root . 'system/engine/controller.php';
require $root . 'system/library/config.php';
require $root . 'system/library/document.php';
require $root . 'system/library/pagination.php';
require $root . 'system/helper/utf8.php';
require $root . 'admin/controller/customer/customer.php';

$registry = new Registry();
$config = new Config();
$config->set('config_limit_admin', 20);
$registry->set('config', $config);
$registry->set('document', new Document());
$registry->set('request', (object)array('get' => array('filter_name' => 'Same Name')));
$registry->set('session', (object)array('data' => array('user_token' => 'test-token')));
$registry->set('language', new class {
    public function get($key) { return $key === 'date_format_short' ? 'Y-m-d' : $key; }
});
$registry->set('url', new class {
    public function link($route, $args, $secure) { return '/admin/index.php?route=' . $route . '&' . $args; }
});
$registry->set('response', new class {
    public function setOutput($output) {}
});
$registry->set('model_customer_customer', new class {
    public function getTotalCustomers($filters) { return 2; }
    public function getCustomers($filters) {
        $customer = array('name' => 'Same Name', 'customer_group' => 'Default', 'status' => 1,
            'ip' => '127.0.0.1', 'date_added' => '2025-01-02');
        return array(
            array('customer_id' => 42, 'email' => 'one@example.test') + $customer,
            array('customer_id' => 77, 'email' => 'two@example.test') + $customer
        );
    }
    public function getLoginAttemptsByEmails($emails) { return array(); }
});
$registry->set('model_setting_store', new class {
    public function getStores() { return array(); }
});
$registry->set('model_customer_customer_group', new class {
    public function getCustomerGroups() { return array(); }
});
$load = new class {
    public $customers = array();
    public function controller($route) { return ''; }
    public function language($route) {}
    public function model($route) {}
    public function view($route, $data) {
        $this->customers = $data['customers'];
        return '';
    }
};
$registry->set('load', $load);
$user = new class {
    public $canAccessOrders = true;
    public function hasPermission($permission, $route) {
        return $this->canAccessOrders && $permission === 'access' && $route === 'sale/order';
    }
};
$registry->set('user', $user);
$controller = new ControllerCustomerCustomer($registry);
$controller->index();
foreach (array(42, 77) as $index => $id) {
    parse_str(parse_url($load->customers[$index]['orders'] ?? '', PHP_URL_QUERY) ?? '', $params);
    if ($params !== array('route' => 'sale/order', 'user_token' => 'test-token', 'filter_customer_id' => (string)$id)) {
        throw new RuntimeException('Each same-name customer must link to their own orders without inheriting the customer-list search.');
    }
}
$user->canAccessOrders = false;
$controller->index();
if (array_column($load->customers, 'orders') !== array('', '')) {
    throw new RuntimeException('Editing customers must not grant an orders shortcut without access to orders.');
}
echo "PASS: exact customer shortcuts and role-based visibility.\n";
