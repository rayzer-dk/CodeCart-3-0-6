<?php
declare(strict_types=1);

// Reuse the production refresh loop. Only the vendor method signatures are fixtures.
require dirname(__DIR__) . '/tools/qa_unishop2_ocmod.php';
require $root . '/upload/system/engine/model.php';
require $root . '/upload/system/engine/registry.php';
require $root . '/upload/system/library/config.php';
require $root . '/upload/system/helper/utf8.php';
require $root . '/upload/system/library/codecart/src/SmartSearch.php';
require $root . '/upload/system/library/codecart/src/SeoUrlIndex.php';
require $root . '/upload/system/library/codecart/src/SpamService.php';

$adapter = xml(file_get_contents($root . '/bonus-source/unishop2_compatibility/install.xml'));
$patch = static function (string $file, string $source) use ($apply, $adapter): string {
    $count = 0;
    foreach ($adapter->getElementsByTagName('file') as $entry) {
        if ($entry->getAttribute('path') !== $file) { continue; }
        foreach ($entry->getElementsByTagName('operation') as $op) {
            [$source, $found] = $apply($source, $op, 'unishop2_compatibility_pro_100', '1.2.0', $file);
            check($found, 'Missing search adapter anchor in ' . $file);
            $count++;
        }
    }
    check($count > 0, 'No adapter operations for ' . $file);
    return $source;
};

$catalogFile = 'catalog/model/catalog/product.php';
$coreSource = $patch($catalogFile, file_get_contents($root . '/upload/' . $catalogFile));
// Emulate the optional PRO module's ID constraint after it has consumed the search term.
$manufacturer = 'if (!empty($data[\'filter_manufacturer_id\'])) {';
$restrict = <<<'PHP'
if (isset($data['smart_search_pro_ids'])) {
    $ids = array_map('intval', $data['smart_search_pro_ids']);
    $sql .= $ids ? ' AND p.product_id IN (' . implode(',', $ids) . ')' : ' AND 1=0';
}
PHP;
loadPhpFixture(str_replace($manufacturer, $restrict . "\n" . $manufacturer, $coreSource, $occurrences));
check($occurrences === 2, 'List and count ID restrictions');
loadPhpFixture($patch('catalog/model/extension/module/uni_search.php', <<<'SOURCE'
<?php
class ThemeSearchFixture extends Model {
    public function getProducts($data = []) {
        throw new LogicException('Theme product lookup used');
    }
    public function getTotalProducts($data = []) {
        throw new LogicException('Theme total used');
    }
    public function getProductCategories($data = []) {
        throw new LogicException('Theme categories used');
    }
    public function clean($query) { return $this->getCorrectedString($query); }
    private function getCorrectedString($string) {
        return 'original';
    }
}
SOURCE));
loadPhpFixture($patch('catalog/controller/common/uni_live_search.php', <<<'SOURCE'
<?php
class HeaderSearchFixture extends Model {
    public function suggest($input, $enabled) {
        $uniset = $enabled ? ['search'=>['status'=>1]] : [];
        $this->request->post = ['filter_name'=>$input];
        $search = isset($this->request->post['filter_name']) ? trim($this->request->post['filter_name']) : '';
        $search_order = $search_sort = '';
        $data['products'] = [];
        if (!$search) { return [[], 0]; }
        $filter_data = ['filter_name'=>$search, 'filter_tag'=>$search, 'limit'=>1, 'start'=>0];
        $products = $this->{isset($uniset['search']['status']) ? 'model_extension_module_uni_search' : 'model_catalog_product'}->getProducts($filter_data);
        $products_total = $this->{isset($uniset['search']['status']) ? 'model_extension_module_uni_search' : 'model_catalog_product'}->getTotalProducts($filter_data);
        return [$products, $products_total];
    }
    public function special($price, $uniset) {
        $result = ['special'=>12];
        if ((float)$result['special']) {
            return true;
        }
        return false;
    }
}
SOURCE));

$pdo = new PDO(getenv('RELATION_TEST_DSN'), getenv('RELATION_TEST_USER'), getenv('RELATION_TEST_PASSWORD'), [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
$schema = file_get_contents($root . '/upload/install/opencart.sql');
$pdo->exec("SET SESSION sql_mode=''");
foreach (['product','product_description','product_to_store','product_to_category','product_discount','product_special','product_reward',
          'manufacturer','manufacturer_to_store','review','stock_status','category','category_path','category_to_store','category_description'] as $table) {
    check((bool)preg_match('~CREATE TABLE `oc_' . $table . '` .*?;~s', $schema, $ddl), 'Missing installer table ' . $table);
    $pdo->exec(str_replace('CREATE TABLE `oc_', 'CREATE TEMPORARY TABLE `qa_', $ddl[0]));
}
$pdo->exec("INSERT INTO qa_product (product_id, model, status, date_available) VALUES
    (1,'FTH-062',1,'2020-01-01'), (2,'KIT',1,'2020-01-01'), (3,'OFF',0,'2020-01-01'),
    (4,'OTHER',1,'2020-01-01'), (5,'FUTURE',1,'2099-01-01'), (6,'NOLOCAL',1,'2020-01-01')");
$pdo->exec("INSERT INTO qa_product_description (product_id, language_id, name) VALUES
    (1,1,'Bearing SKF'),(1,2,'Подшипник SKF'),(1,3,'Підшипник SKF'),(1,4,'Kugleleje SKF'),
    (2,1,'Bearing kit'),(2,2,'Комплект подшипников'),
    (3,1,'Bad A'),(3,2,'Подшипник SKF'),(4,1,'Bad B'),(4,2,'Подшипник SKF'),
    (5,1,'Bad C'),(5,2,'Подшипник SKF'),(6,2,'Подшипник SKF')");
$pdo->exec('INSERT INTO qa_product_to_store VALUES (1,0),(2,0),(3,0),(4,1),(5,0),(6,0)');
$pdo->exec('INSERT INTO qa_category (category_id,status) VALUES (9,1),(10,1)');
$pdo->exec("INSERT INTO qa_category_description (category_id, language_id, name) VALUES (9,1,'Parts'),(10,1,'Kits')");
$pdo->exec('INSERT INTO qa_category_to_store VALUES (9,0),(10,0)');
$pdo->exec('INSERT INTO qa_product_to_category (product_id,category_id) VALUES (1,9),(2,10)');
$registry = new Registry();
$config = new Config();
$config->set('config_store_id', 0);
$config->set('codecart_spam_service_status', 0);
$registry->set('config', $config);
$registry->set('request', new stdClass());
$registry->set('cache', new class {
    public function get($key) { return null; }
    public function set($key, $value) {}
});
$registry->set('db', new class($pdo) {
    public function __construct(private PDO $pdo) {}
    public function escape($value) { return substr($this->pdo->quote((string)$value), 1, -1); }
    public function query($sql) {
        $rows = $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        return (object)['row'=>$rows[0] ?? [], 'rows'=>$rows, 'num_rows'=>count($rows)];
    }
});
$registry->set('model_catalog_product', new ModelCatalogProduct($registry));
$theme = new ThemeSearchFixture($registry);
$registry->set('model_extension_module_uni_search', $theme);
$live = new HeaderSearchFixture($registry);
check($theme->clean('æøå') === 'original', 'Non-CodeCart fallback');
define('CODECART_PACKAGE_BUILD', '2.6.8');
check($theme->clean(' їжак øæå ') === 'їжак øæå', 'Unicode query was changed');
check(!$live->special(false, ['livesearch'=>['price'=>1]]) && !$live->special('20', []) && $live->special('20', ['livesearch'=>['price'=>1]]), 'Guest price visibility');
check($live->suggest('a', true) === [[],0] && $live->suggest([], true) === [[],0], 'Short/invalid input');
check($theme->getProducts([]) === [] && $theme->getTotalProducts([]) === 0, 'Empty query');
foreach ([[1,'Подшипник SKF','Bearing SKF'],[2,'Bearing SKF','Подшипник SKF'],[1,'Підшипник SKF','Bearing SKF'],
          [3,'Kugleleje','Підшипник SKF'],[4,'подшипник SKF','Kugleleje SKF'],[1,'FTH 062','Bearing SKF']] as [$lang,$term,$title]) {
    $config->set('config_language_id', $lang);
    $criteria = ['filter_name'=>$term,'filter_tag'=>'','start'=>0,'limit'=>5];
    $rows = $theme->getProducts($criteria);
    check(count($rows) === 1 && ($rows[1]['name'] ?? '') === $title && (int)$theme->getTotalProducts($criteria) === 1, 'Full search ' . $term);
    foreach ([true,false] as $enabled) {
        [$matches,$total] = $live->suggest($term, $enabled);
        check((int)$total === 1 && ($matches[1]['name'] ?? '') === $title, 'Header search ' . $term);
    }
}
$config->set('config_language_id', 1);
$criteria = ['filter_name'=>'Подшипник','limit'=>1,'sort'=>'pd.name','order'=>'ASC'];
check((int)$theme->getTotalProducts($criteria) === 2, 'Scope and total');
check(count($theme->getProductCategories($criteria)) === 2, 'Facet beyond first page');
$first = $theme->getProducts($criteria + ['start'=>0]);
$second = $theme->getProducts($criteria + ['start'=>1]);
check(array_column($first, 'name') === ['Bearing kit'] && array_column($second, 'name') === ['Bearing SKF'], 'Alphabetical pagination');
check((int)$theme->getTotalProducts($criteria + ['filter_category_id'=>9]) === 1, 'Category filter');
check((int)$theme->getTotalProducts(['filter_name'=>'nonsensicalzzz']) === 0, 'No match');
check(isset($live->suggest('Подшипнк SKF', true)[0][1]), 'Live typo correction');
$config->set('config_theme', 'unishop2');
$config->set('module_smart_search_pro_status', 1);
$coreModel = $registry->get('model_catalog_product');
$miss = ['filter_name'=>'', 'filter_tag'=>'', 'smart_search_pro_query'=>'подшипник skf', 'smart_search_pro_ids'=>[]];
check((int)$coreModel->getTotalProducts($miss) === 0, 'Respect disabled cross-language setting');
$config->set('module_smart_search_pro_cross_language', 1);
check((int)$coreModel->getTotalProducts($miss) === 1 && isset($coreModel->getProducts($miss)[1]), 'Empty PRO index result');
$hit = array_replace($miss, ['smart_search_pro_ids'=>[2]]);
check((int)$coreModel->getTotalProducts($hit) === 1 && isset($coreModel->getProducts($hit)[2]), 'Keep PRO candidates');
$ranked = array_replace($miss, ['smart_search_pro_ids'=>[1, 2], 'smart_search_pro_order'=>'ignored']);
check(array_keys($coreModel->getProducts($ranked)) === [1, 2], 'Relevance order survives hydration');
check(array_keys($coreModel->getProducts($ranked + ['sort'=>'pd.name', 'order'=>'ASC'])) === [2, 1], 'Explicit order wins');
check(array_keys($coreModel->getProducts($ranked + ['start'=>1, 'limit'=>1])) === [2], 'Rank before pagination');
check(array_keys($coreModel->getProducts($ranked + ['filter_category_id'=>10])) === [2], 'Ranked category subset');
$pro = new class {
    public array $criteria = [];
    public function prepareNative($data) { return $this->criteria; }
};
$registry->set('model_extension_module_smart_search_pro', $pro);
$pro->criteria = $miss;
check(array_column($theme->getProductCategories($criteria), 'name') === ['Parts'], 'PRO fallback category');
$pro->criteria = $hit;
check(array_column($theme->getProductCategories($criteria), 'name') === ['Kits'], 'PRO category');
echo "PASS: multilingual product lookup, counts, facets, scope and header search\n";
