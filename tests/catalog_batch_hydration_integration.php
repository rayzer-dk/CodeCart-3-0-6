<?php
declare(strict_types=1);
// Only disposable CI services; all fixture tables are temporary.
if (getenv('CC_SCHEMA_TEST_HOST') !== '127.0.0.1') {
    throw new RuntimeException('Isolated catalog fixture required');
}
define('DB_PREFIX', 'qa_');
$root = dirname(__DIR__);
require $root . '/upload/system/engine/model.php';
require $root . '/upload/system/engine/registry.php';
require $root . '/upload/system/library/codecart/src/SeoUrlIndex.php';
require $root . '/upload/catalog/model/catalog/product.php';
$pdo = new PDO('mysql:host=127.0.0.1;port=3306;dbname=cc_schema_test;charset=utf8mb4', 'cc_test', 'cc_test', array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_STRINGIFY_FETCHES => true));
$schema = file_get_contents($root . '/upload/install/opencart.sql');
foreach (array('product', 'product_description', 'product_to_store', 'manufacturer', 'product_discount', 'product_special', 'product_reward', 'stock_status', 'review', 'category_path', 'product_to_category') as $table) {
    if (!preg_match('/CREATE TABLE `oc_' . $table . '`\s*\([\s\S]*?;/i', $schema, $match)) {
        throw new RuntimeException('Missing installer schema: ' . $table);
    }
    $pdo->exec(str_replace('CREATE TABLE `oc_', 'CREATE TEMPORARY TABLE `qa_', $match[0]));
}
$db = new class($pdo) {
    public $queries = array();
    private $pdo;
    public function __construct(PDO $pdo) { $this->pdo = $pdo; }
    public function query($sql) {
        $this->queries[] = $sql;
        // MySQL cannot open one temporary table twice in one statement.
        $fixtureSql = str_replace('FROM qa_product_special ps_selected ', 'FROM qa_product_special_copy ps_selected ', $sql);
        $rows = $this->pdo->query($fixtureSql)->fetchAll(PDO::FETCH_ASSOC);
        return (object)array('rows' => $rows, 'row' => $rows[0] ?? array(), 'num_rows' => count($rows));
    }
};
$config = new class {
    public $group = 1;
    public $language = 1;
    public function get($key) {
        return array('config_customer_group_id' => $this->group, 'config_language_id' => $this->language, 'config_store_id' => 0, 'config_seo_url' => false)[$key] ?? null;
    }
};
$registry = new Registry();
$registry->set('db', $db);
$registry->set('config', $config);
$model = new ModelCatalogProduct($registry);
$insert = $pdo->prepare("INSERT INTO qa_product(product_id,model,sku,upc,ean,jan,isbn,mpn,location,stock_status_id,manufacturer_id,price,tax_class_id,status,date_available,date_added,date_modified) VALUES(?,'M','','','','','','','',1,0,100,0,?,'2020-01-01',NOW(),NOW())");
$desc = $pdo->prepare("INSERT INTO qa_product_description(product_id,language_id,name,description,tag,meta_title,meta_description,meta_keyword,meta_h1) VALUES(?,?,?,'','','','','','')");
$store = $pdo->prepare("INSERT INTO qa_product_to_store(product_id,store_id) VALUES(?,?)");
for ($i = 1; $i <= 504; $i++) {
    $insert->execute(array($i, $i === 502 ? 0 : 1));
    $desc->execute(array($i, $i === 504 ? 2 : 1, 'P' . $i));
    $store->execute(array($i, $i === 503 ? 1 : 0));
}
$pdo->exec("INSERT INTO qa_stock_status(stock_status_id,language_id,name) VALUES(1,1,'In stock'),(1,2,'Other language')");
$pdo->exec("INSERT INTO qa_review(product_id,customer_id,author,text,rating,status,date_added,date_modified) VALUES(1,1,'A','',4,1,NOW(),NOW()),(1,1,'B','',5,1,NOW(),NOW()),(1,1,'C','',1,0,NOW(),NOW()),(500,1,'D','',2,1,NOW(),NOW()),(501,1,'E','',3,1,NOW(),NOW()),(502,1,'F','',5,1,NOW(),NOW())");
$pdo->exec("INSERT INTO qa_product_discount(product_id,customer_group_id,quantity,priority,price,date_start,date_end) VALUES(1,1,1,1,80,'2020-01-01','9999-12-31'),(1,1,1,1,70,'2020-01-01','9999-12-31'),(1,1,1,2,40,'2020-01-01','9999-12-31'),(1,1,2,0,1,'2020-01-01','9999-12-31'),(1,1,1,0,1,'9999-01-01','9999-12-31'),(1,2,1,1,60,'2020-01-01','9999-12-31'),(2,1,1,1,0,'2020-01-01','9999-12-31')");
$pdo->exec("INSERT INTO qa_product_special(product_id,customer_group_id,priority,price,date_start,date_end) VALUES(1,1,1,50,'2020-01-01','9999-12-31'),(1,1,2,30,'2020-01-01','9999-12-31'),(1,1,0,1,'2020-01-01','2021-01-01'),(1,2,1,45,'2020-01-01','9999-12-31')");
$pdo->exec("INSERT INTO qa_product_reward(product_id,customer_group_id,points) VALUES(1,1,12),(1,2,15)");
function checkCatalog($condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}
checkCatalog($model->getProductCardsByIds(array()) === array() && count($db->queries) === 0, 'empty IDs do not query');
$ids = array_merge(range(501, 1), array(501, 0, -1, 502, 503, 504, 999));
$cards = $model->getProductCardsByIds($ids);
checkCatalog(array_column($cards, 'product_id') === range(501, 1), 'order, duplicate, store, language and status filtering');
checkCatalog(count($db->queries) === 2, 'two bounded hydration queries for over 500 IDs');
$byId = array_column($cards, null, 'product_id');
checkCatalog($byId[1]['rating'] === 5.0 && $byId[1]['reviews'] === 2, 'approved reviews only');
checkCatalog($byId[2]['rating'] === 0.0 && $byId[2]['reviews'] === 0, 'missing reviews');
checkCatalog($byId[500]['rating'] === 2.0 && $byId[501]['rating'] === 3.0, 'reviews across batches');
checkCatalog($byId[1]['price'] === 70.0 && $byId[1]['special'] === 50.0 && (int)$byId[1]['reward'] === 12, 'active group price, priority, tie, reward');
checkCatalog($byId[2]['price'] === 0.0 && $byId[2]['special'] === null, 'zero discount and absent special');
checkCatalog($byId[1]['stock_status'] === 'In stock', 'localized stock');
$config->group = 2;
$other = $model->getProductCardsByIds(array(1))[0];
checkCatalog($other['price'] === 60.0 && $other['special'] === 45.0 && (int)$other['reward'] === 15, 'customer group isolation');
// Compare the previous correlated review lookups with the new bounded aggregate.
$config->group = 1;
$model->getProductCardsByIds(range(1, 100));
$optimizedSql = end($db->queries);
$legacySql = str_replace(
    'review_stats.rating AS rating, COALESCE(review_stats.reviews, 0) AS reviews',
    "(SELECT AVG(r.rating) FROM qa_review r WHERE r.product_id = p.product_id AND r.status = '1') AS rating, (SELECT COUNT(*) FROM qa_review r2 WHERE r2.product_id = p.product_id AND r2.status = '1') AS reviews",
    $optimizedSql
);
$joinStart = strpos($legacySql, ' LEFT JOIN (SELECT r.product_id, AVG(r.rating)');
$joinEnd = strpos($legacySql, ' WHERE p.product_id IN (', $joinStart === false ? 0 : $joinStart);
checkCatalog($joinStart !== false && $joinEnd !== false && $joinEnd > $joinStart, 'bounded review join');
$legacySql = substr_replace($legacySql, '', $joinStart, $joinEnd - $joinStart);
checkCatalog($legacySql !== $optimizedSql && strpos($legacySql, 'review_stats') === false, 'legacy comparison SQL');
/* MySQL cannot reopen a temporary table under multiple aliases. Compare the
 * correlated baseline with two independent copies of the review fixture. */
$pdo->exec('CREATE TEMPORARY TABLE qa_review_copy LIKE qa_review');
$pdo->exec('INSERT INTO qa_review_copy SELECT * FROM qa_review');
$legacySql = str_replace('FROM qa_review r2 ', 'FROM qa_review_copy r2 ', $legacySql);
$legacyRows = $pdo->query($legacySql)->fetchAll(PDO::FETCH_ASSOC);
$optimizedRows = $pdo->query($optimizedSql)->fetchAll(PDO::FETCH_ASSOC);
checkCatalog(count($legacyRows) === count($optimizedRows), 'baseline row count');
foreach ($legacyRows as $i => $row) {
    checkCatalog($row['product_id'] === $optimizedRows[$i]['product_id'], 'baseline ordering');
    checkCatalog((float)$row['rating'] === (float)$optimizedRows[$i]['rating'] && (int)$row['reviews'] === (int)$optimizedRows[$i]['reviews'], 'baseline review values');
    unset($row['rating'], $row['reviews']);
    $candidate = $optimizedRows[$i];
    unset($candidate['rating'], $candidate['reviews']);
    checkCatalog($row === $candidate, 'baseline full product row');
}
foreach (array('legacy' => $legacySql, 'batched' => $optimizedSql) as $label => $sql) {
    $plan = $pdo->query('EXPLAIN ' . $sql)->fetchAll(PDO::FETCH_ASSOC);
    echo $label . ' fixture EXPLAIN: ' . json_encode($plan, JSON_UNESCAPED_SLASHES) . PHP_EOL;
}
// Compare a set-based price candidate with indexed scalar price lookups.
// This is a fixture-only query, not a production dependency on window functions.
$priceIds = implode(',', range(1, 100));
foreach (array(1, 2) as $group) {
    $active = "date_start < NOW() AND (date_end < '1000-01-01' OR date_end > NOW())";
    $discountWhere = "customer_group_id = " . $group . " AND quantity = 1 AND " . $active;
    $specialWhere = "customer_group_id = " . $group . " AND " . $active;
    $scalar = "SELECT p.product_id, (SELECT price FROM qa_product_discount d WHERE d.product_id = p.product_id AND " . $discountWhere . " ORDER BY priority, price LIMIT 1) AS discount, (SELECT price FROM qa_product_special s WHERE s.product_id = p.product_id AND " . $specialWhere . " ORDER BY priority, price LIMIT 1) AS special FROM qa_product p WHERE p.product_id IN (" . $priceIds . ") ORDER BY p.product_id";
    $ranked = "SELECT p.product_id, d.price AS discount, s.price AS special FROM qa_product p LEFT JOIN (SELECT product_id, price, ROW_NUMBER() OVER (PARTITION BY product_id ORDER BY priority, price) AS rn FROM qa_product_discount WHERE product_id IN (" . $priceIds . ") AND " . $discountWhere . ") d ON d.product_id = p.product_id AND d.rn = 1 LEFT JOIN (SELECT product_id, price, ROW_NUMBER() OVER (PARTITION BY product_id ORDER BY priority, price) AS rn FROM qa_product_special WHERE product_id IN (" . $priceIds . ") AND " . $specialWhere . ") s ON s.product_id = p.product_id AND s.rn = 1 WHERE p.product_id IN (" . $priceIds . ") ORDER BY p.product_id";
    checkCatalog($pdo->query($scalar)->fetchAll(PDO::FETCH_ASSOC) === $pdo->query($ranked)->fetchAll(PDO::FETCH_ASSOC), 'price candidate matches scalar priority, quantity, dates and customer group ' . $group);
    foreach (array('scalar' => $scalar, 'ranked' => $ranked) as $label => $sql) {
        echo 'price ' . $label . ' group ' . $group . ' fixture EXPLAIN: ' . json_encode($pdo->query('EXPLAIN ' . $sql)->fetchAll(PDO::FETCH_ASSOC), JSON_UNESCAPED_SLASHES) . PHP_EOL;
    }
}
// Exercise the actual production listing methods, not just candidate SQL.
$pdo->exec("INSERT INTO qa_product_special(product_id,customer_group_id,priority,price,date_start,date_end) VALUES(3,1,1,0,'2020-01-01','9999-12-31'),(4,1,1,45,'2020-01-01','9999-12-31'),(4,1,0,1,'9999-01-01','9999-12-31'),(504,1,1,0,'2020-01-01','9999-12-31')");
$pdo->exec('CREATE TEMPORARY TABLE qa_product_special_copy LIKE qa_product_special');
$pdo->exec('INSERT INTO qa_product_special_copy SELECT * FROM qa_product_special');
$config->group = 1;
$db->queries = array();
$listing = $model->getProducts(array('sort'=>'p.price','order'=>'ASC','start'=>0,'limit'=>4));
checkCatalog(array_keys($listing) === array(2,3,4,1), 'effective price ASC including zero, priority and future special');
checkCatalog(count($db->queries) === 2, 'price listing and one hydration query');
checkCatalog(strpos($db->queries[0], 'ORDER BY COALESCE(') !== false && strpos($db->queries[0], ' AS discount') === false && strpos($db->queries[0], ' AS special') === false, 'no eager price aliases in native sort');
$plan = $pdo->query('EXPLAIN ' . $db->queries[0])->fetchAll(PDO::FETCH_ASSOC);
echo 'effective price sort fixture EXPLAIN: ' . json_encode($plan, JSON_UNESCAPED_SLASHES) . PHP_EOL;
$page = $model->getProducts(array('sort'=>'p.price','order'=>'ASC','start'=>2,'limit'=>2));
checkCatalog(array_keys($page) === array(4,1), 'effective price pagination');
foreach (array('ASC'=>array(3,4,1),'DESC'=>array(1,4,3)) as $direction=>$expected) {
    $db->queries = array();
    $offers = $model->getProductSpecials(array('sort'=>'ps.price','order'=>$direction,'start'=>0,'limit'=>20));
    checkCatalog(array_keys($offers) === $expected, 'promotion sort uses displayed price ' . $direction);
    checkCatalog(strpos($db->queries[0], ' AS rating') === false, 'promotion price sort does not calculate all reviews');
    checkCatalog(count($db->queries) === 2, 'promotion listing and one hydration query');
}
checkCatalog((int)$model->getTotalProductSpecials() === 3, 'promotion count uses the same language as listing');
checkCatalog(array_keys($model->getProductSpecials(array('sort'=>'pd.name','order'=>'ASC','start'=>0,'limit'=>20))) === array(1,3,4), 'localized promotion name ordering');
$db->queries = array();
$model->getProductSpecials(array('sort'=>'rating','order'=>'DESC','start'=>0,'limit'=>20));
checkCatalog(strpos($db->queries[0], ' AS rating') !== false, 'retain rating for rating sort');
$config->group = 2;
checkCatalog(array_keys($model->getProductSpecials(array('sort'=>'ps.price','order'=>'ASC','start'=>0,'limit'=>20))) === array(1), 'promotion group isolation');
// Missing translations must not consume the limit in any native or legacy collection.
$pdo->exec("UPDATE qa_product SET date_added='2020-01-01', viewed=0, sort_order=100");
$pdo->exec("UPDATE qa_product SET date_added='2025-01-01', viewed=100, sort_order=0 WHERE product_id=504");
$pdo->exec("UPDATE qa_product SET date_added='2024-01-01', viewed=90, sort_order=1 WHERE product_id=1");
$pdo->exec("UPDATE qa_product SET sort_order=2 WHERE product_id=2");
$pdo->exec("INSERT INTO qa_category_path(category_id,path_id,level) VALUES(10,10,0),(11,10,0),(11,11,1)");
$pdo->exec("INSERT INTO qa_product_to_category(product_id,category_id) VALUES(504,10),(1,10),(504,11),(1,11)");
$pdo->exec("CREATE TEMPORARY TABLE qa_order (order_id INT PRIMARY KEY, order_status_id INT NOT NULL)");
$pdo->exec("CREATE TEMPORARY TABLE qa_order_product (order_id INT, product_id INT, quantity INT)");
$pdo->exec("INSERT INTO qa_order VALUES(1,1)");
$pdo->exec("INSERT INTO qa_order_product VALUES(1,504,100),(1,1,90)");
$registry->set('cache', new class {
    public function get($key) { return false; }
    public function set($key, $value) {}
});
$config->group = 1;
foreach (array(1=>1, 2=>504) as $language=>$expected) {
    $config->language = $language;
    foreach (array('getLatestProductCards','getPopularProductCards','getBestSellerProductCards','getLatestProducts','getPopularProducts','getBestSellerProducts') as $method) {
        checkCatalog(array_column($model->$method(1), 'product_id') === array($expected), $method . ' language before limit');
    }
    checkCatalog($model->getProductIdsByCategory(10, true, 1) === array($expected), 'subcategory language before limit');
    checkCatalog($model->getProductIdsByCategory(10, false, 1) === array($expected), 'category language before limit');
    $pdo->exec("UPDATE qa_product SET manufacturer_id=1 WHERE product_id IN (1,504)");
    checkCatalog($model->getProductIdsByManufacturer(1,1) === array($expected), 'manufacturer language before limit');
}
// Equal priorities: a lower-priority cheap offer must not win the collection.
$pdo->exec("UPDATE qa_product SET sort_order=0 WHERE product_id IN (1,4,504)");
$pdo->exec("DELETE FROM qa_product_special WHERE product_id IN (1,4)");
$pdo->exec("INSERT INTO qa_product_special(product_id,customer_group_id,priority,price,date_start,date_end) VALUES(1,1,1,100,'2020-01-01','9999-12-31'),(1,1,2,10,'2020-01-01','9999-12-31'),(4,1,1,50,'2020-01-01','9999-12-31'),(4,1,1,50,'2020-01-01','9999-12-31')");
$pdo->exec('DELETE FROM qa_product_special_copy');
$pdo->exec('INSERT INTO qa_product_special_copy SELECT * FROM qa_product_special');
$config->language = 1;
$offers = $model->getSpecialProductCards(2);
checkCatalog(array_column($offers,'product_id') === array(4,1), 'special collection ranks winning offers without duplicates');
checkCatalog(array_column($offers,'special') === array(50.0,100.0), 'special collection price matches hydration');
$config->language = 2;
checkCatalog(array_column($model->getSpecialProductCards(1),'product_id') === array(504), 'special collection filters language before limit');
echo "Catalog batch hydration integration PASS\n";
