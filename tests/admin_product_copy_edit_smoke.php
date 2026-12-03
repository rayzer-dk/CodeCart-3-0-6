<?php
$root = dirname(__DIR__) . '/upload/';
require_once $root . 'system/engine/registry.php';
require_once $root . 'system/engine/controller.php';
require_once $root . 'system/engine/model.php';
require_once $root . 'system/library/request.php';
require_once $root . 'system/library/url.php';
require_once $root . 'admin/controller/catalog/product.php';
require_once $root . 'admin/model/catalog/product.php';
define('DB_PREFIX', 'qa_');

function checkCopyEdit($condition, $message) {
    if (!$condition) {
        fwrite(STDERR, "FAIL $message\n");
        exit(1);
    }
}

checkCopyEdit(method_exists(ControllerCatalogProduct::class, 'copyAndEdit'), 'the independent row-copy action is missing');

function runCopyEdit($requestMethod, $canModify, $posted, $newId, $bulkAction = false) {
    $registry = new Registry();
    $routeData = array(
        'filter_sku' => 'A & B',
        'filter_quantity_max' => '0',
        'filter_category' => '4',
        'filter_sub_category' => '',
        'sort' => 'pd.name',
        'order' => 'DESC',
        'page' => '3',
        'limit' => '30',
        'product_id' => '7'
    );
    $_SERVER['REQUEST_METHOD'] = $requestMethod;
    $_POST = $posted;
    $_GET = $routeData;
    $registry->set('request', new Request());
    $registry->set('session', (object)array('data' => array('user_token' => 'test-session')));
    $registry->set('url', new Url('http://store.test/admin/', 'https://store.test/admin/'));
    $registry->set('load', new class {
        public function model($route) {}
        public function language($route) {}
    });
    $registry->set('language', new class {
        public function get($key) { return $key; }
    });
    $registry->set('document', new class {
        public function setTitle($title) {}
    });
    $registry->set('user', new class($canModify) {
        public function __construct(private bool $canModify) {}
        public function hasPermission($type, $route) {
            return $this->canModify && $type === 'modify' && $route === 'catalog/product';
        }
    });
    $model = new class($newId) {
        public array $copied = array();
        public function __construct(private ?int $newId) {}
        public function copyProduct($productId) {
            $this->copied[] = (int)$productId;
            return $this->newId;
        }
    };
    $registry->set('model_catalog_product', $model);
    $response = new class {
        public array $query = array();
        public ?int $status = null;
        public function redirect($url, $status = 302) {
            parse_str(parse_url(html_entity_decode($url), PHP_URL_QUERY), $this->query);
            $this->status = $status;
        }
    };
    $registry->set('response', $response);

    $controller = new class($registry) extends ControllerCatalogProduct {
        public bool $renderedList = false;
        protected function getList() { $this->renderedList = true; }
    };

    if ($bulkAction) {
        $controller->copy();
    } else {
        $controller->copyAndEdit();
    }

    return array($model->copied, $response->query, $response->status, $controller->renderedList);
}

[$copied, $query, $status, $renderedList] = runCopyEdit('POST', true, array('copy_product_id' => '7', 'selected' => array('8', '9')), 13);
checkCopyEdit($copied === array(7), 'the row operation must copy only the row button’s ID');
checkCopyEdit($status === 303 && !$renderedList, 'successful POST must redirect using POST/Redirect/GET');
checkCopyEdit($query['route'] === 'catalog/product/edit' && $query['product_id'] === '13', 'destination must be the new card, not the original');
checkCopyEdit(
    $query['filter_sku'] === 'A & B' && $query['filter_quantity_max'] === '0' && $query['filter_category'] === '4'
    && isset($query['filter_sub_category']) && $query['sort'] === 'pd.name' && $query['order'] === 'DESC'
    && $query['page'] === '3' && $query['limit'] === '30' && $query['user_token'] === 'test-session',
    'opening a copy must preserve the catalog filters, order and pagination'
);

foreach (array(
    array('GET', true, array('copy_product_id' => '7')),
    array('POST', false, array('copy_product_id' => '7')),
    array('POST', true, array('copy_product_id' => array('7'))),
    array('POST', true, array('copy_product_id' => '7x'))
) as [$method, $canModify, $posted]) {
    [$copied, $query, $status, $renderedList] = runCopyEdit($method, $canModify, $posted, 13);
    checkCopyEdit(!$copied && !$query && $status === null && $renderedList, 'invalid requests must not copy or open a card');
}

[$copied, $query, $status, $renderedList] = runCopyEdit('POST', true, array('copy_product_id' => '7'), null);
checkCopyEdit($copied === array(7) && !$query && $status === null && $renderedList, 'missing source must not open an edit card');

[$copied, $query, $status] = runCopyEdit('POST', true, array('selected' => array('8', '9')), 13, true);
checkCopyEdit($copied === array(8, 9) && $query['route'] === 'catalog/product' && $status === 302, 'bulk copy must still copy the selection and return to the list');

$registry = new Registry();
$registry->set('db', new class {
    public function escape($value) { return addslashes($value); }
    public function query($sql) {
        $rows = str_starts_with($sql, 'SELECT DISTINCT * FROM qa_product p')
            ? array(array('model' => 'SOURCE', 'status' => '1', 'sku' => 'SKU-7', 'upc' => '123', 'keyword' => 'existing-slug', 'viewed' => '50'))
            : array();
        return (object)array('num_rows' => count($rows), 'rows' => $rows, 'row' => $rows[0] ?? array());
    }
});
$registry->set('config', new class {
    public function get($key) { return null; }
});
$model = new class($registry) extends ModelCatalogProduct {
    public array $inserted = array();
    public function addProduct($data) {
        $this->inserted = $data;
        return 37;
    }
};
checkCopyEdit($model->copyProduct(7) === 37, 'the model must return the actual new row ID');
checkCopyEdit($model->inserted['status'] === '0' && $model->inserted['sku'] === '' && $model->inserted['upc'] === ''
    && $model->inserted['keyword'] === '' && $model->inserted['viewed'] === '0' && $model->inserted['model'] === 'SOURCE',
    'copy must remain disabled and clear duplicate identifiers as before');

echo "PASS admin row copy, redirect, disabled copy, catalog state, permission, and bulk copy\n";
