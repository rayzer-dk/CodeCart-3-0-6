<?php
declare(strict_types=1);
$root = dirname(__DIR__);
$xml = simplexml_load_file($root . '/bonus-source/unishop2_compatibility/install.xml');
if (!$xml || (string)$xml->code !== 'unishop2_compatibility_pro_100' || (string)$xml->version !== '1.2.0') {
    throw new RuntimeException('Compatibility modification identity changed');
}
require_once $root . '/upload/system/helper/codecart_patch_level.php';
foreach ([80235, 80336, 80427, 80512] as $fixed) {
    if (!codecart_php_patch_notice($fixed - 1) || codecart_php_patch_notice($fixed)) {
        throw new RuntimeException('Unexpected PHP patch notice boundary');
    }
}
$fixtures = [
    'catalog/controller/extension/module/uni_new_data.php' => <<<'PHP'
$values = [$uniset[$lang_id]['quick_order_icon'], $uniset[$lang_id]['quick_order_title'], $uniset['catalog']['rating']['type'], $uniset['catalog']['price_cart_in_one_line'], $uniset['qty_switch']['type']];
PHP,
    'catalog/model/extension/module/uni_new_data.php' => <<<'PHP'
$values = [$uniset[$lang_id]['quick_order_icon'], $uniset[$lang_id]['quick_order_title'], $uniset['quick_order']['status'], $uniset['stock_indicator']['show_on_pages'], $uniset['cart_btn']['normal']['icon'][$lang_id], $uniset['cart_btn']['normal']['text'][$lang_id], $uniset['cart_btn']['outstock']['icon'][$lang_id], $uniset['cart_btn']['outstock']['text'][$lang_id], $uniset['cart_btn']['outstock']['status']];
PHP,
];
$searchPositions = [
    'catalog/model/extension/module/uni_search.php' => ['after', 'after', 'after', 'after'],
    'catalog/model/catalog/product.php' => ['after', 'before'],
    'catalog/controller/common/uni_live_search.php' => ['replace', 'replace', 'replace', 'replace', 'after'],
    'catalog/controller/product/search.php' => ['after'],
    'catalog/view/theme/unishop2/template/product/search.twig' => ['before', 'replace'],
];
// Optional admin theme operations must also be covered, not silently ignored.
$searchPositions['admin/view/template/extension/module/uni_settings.twig'] = ['after'];
$searchPositions['admin/view/template/extension/module/uni_category_wall_v2.twig'] = ['replace'];
$targets = array_map('count', $searchPositions) + [
    'catalog/controller/checkout/uni_checkout.php' => 1,
    'catalog/view/theme/unishop2/template/checkout/uni_checkout.twig' => 1,
    'catalog/controller/tool/uni_tool.php' => 1,
    'catalog/controller/extension/module/uni_new_data.php' => 5,
    'catalog/model/extension/module/uni_new_data.php' => 9,
    'catalog/view/theme/unishop2/template/common/header.twig' => 2,
    'catalog/view/theme/unishop2/template/common/language.twig' => 3,
    'catalog/controller/extension/feed/uni_news_sitemap.php' => 5,
    'catalog/controller/information/uni_news_story.php' => 1,
    'system/engine/loader.php' => 1,
    'catalog/view/theme/unishop2/template/product/product.twig' => 3,
    'catalog/view/theme/unishop2/template/product/product.twig|catalog/view/theme/unishop2/template/product/category.twig|catalog/view/theme/unishop2/template/blog/article.twig' => 1,
    'catalog/view/theme/unishop2/template/extension/module/blog_latest.twig|catalog/view/theme/unishop2/template/extension/module/blog_featured.twig|catalog/view/theme/unishop2/template/extension/module/featured_article.twig' => 3,
    'catalog/view/theme/unishop2/template/blog/article.twig|catalog/view/theme/unishop2/template/information/uni_news_story.twig|catalog/view/theme/unishop2/template/extension/module/uni_news_related.twig' => 1,
    'catalog/view/theme/unishop2/template/extension/module/carousel.twig' => 1,
];
$scriptOperation = $xml->xpath('/modification/file[@path="catalog/controller/tool/uni_tool.php"]/operation')[0];
$scriptList = <<<'PHP'
$uni_scripts = [
    $dir_script.'jquery-3.7.1.min.js',
    $dir_script.'bootstrap.min.js',
    $dir_script.'common.js',
];
PHP;
$updated = str_replace((string)$scriptOperation->search, (string)$scriptOperation->add, $scriptList, $matches);
token_get_all('<?php ' . $updated, TOKEN_PARSE);
if ($matches !== 1 || !str_contains($updated, 'catalog/view/javascript/bootstrap/js/bootstrap.min.js') ||
    str_contains($updated, (string)$scriptOperation->search)) {
    throw new RuntimeException('Unexpected Bootstrap replacement or repeated match');
}
$menuOperation = $xml->xpath('/modification/file[@path="admin/view/template/extension/module/uni_settings.twig"]/operation')[0];
$menuTemplate = '{{ header }}<div id="unishop"><section id="tab-mainmenu"></section></div>';
$menuUpdated = str_replace((string)$menuOperation->search, (string)$menuOperation->search . (string)$menuOperation->add, $menuTemplate, $menuMatches);
if ($menuMatches !== 1 || substr_count($menuUpdated, 'id="ccp-unishop-mainmenu-layout"') !== 1 ||
    !str_contains($menuUpdated, '#unishop #tab-mainmenu .bannerinmenu') ||
    !str_contains($menuUpdated, '{{ header }}')) {
    throw new RuntimeException('Unexpected main menu layout operation');
}
$wallOperation = $xml->xpath('/modification/file[@path="admin/view/template/extension/module/uni_category_wall_v2.twig"]/operation')[0];
$wallFixture = '<input type="checkbox" name="cache" class="form-control" />'
    . '<input type="checkbox" name="view_type" value="1" class="form-control">'
    . '<input type="checkbox" name="unrelated" class="form-control">'
    . '<input type="text" name="cache" class="form-control">';
$wallUpdated = preg_replace((string)$wallOperation->search, (string)$wallOperation->add, $wallFixture, -1, $wallMatches);
if ($wallMatches !== 2 || substr_count($wallUpdated, 'class="form-control"') !== 2 ||
    !str_contains($wallUpdated, 'name="unrelated" class="form-control"') ||
    !str_contains($wallUpdated, 'type="text" name="cache" class="form-control"') ||
    preg_replace((string)$wallOperation->search, (string)$wallOperation->add, $wallUpdated) !== $wallUpdated) {
    throw new RuntimeException('Unexpected category wall checkbox correction');
}
$seen = [];
foreach ($xml->file as $file) {
    $path = (string)$file['path'];
    if (!isset($targets[$path]) || isset($seen[$path]) || count($file->operation) !== $targets[$path]) {
        throw new RuntimeException('Unexpected compatibility target or operation count: ' . $path);
    }
    $seen[$path] = true;
    if (!isset($fixtures[$path])) {
            // Proprietary theme files are not shipped with Core. Check the
            // optional operations' structure without claiming a live theme test.
            $index = 0;
            foreach ($file->operation as $operation) {
                $positions = isset($searchPositions[$path]) ? [$searchPositions[$path][$index]] : ['before', 'replace'];
                $index++;
                $search = (string)$operation->search;
                if ($search === '' || (string)$operation->add === '' ||
                    !in_array((string)$operation->add['position'], $positions, true)) {
                    throw new RuntimeException('Invalid optional theme operation: ' . $path);
                }
                if ((string)$operation->search['regex'] === 'true' && @preg_match($search, '') === false) {
                    throw new RuntimeException('Invalid optional theme regex: ' . $path);
                }
            }
        continue;
    }
    $source = $fixtures[$path];
    foreach ($file->operation as $operation) {
        $pattern = (string)$operation->search;
        $replacement = (string)$operation->add;
        $source = preg_replace($pattern, $replacement, $source, -1, $count);
        if ($source === null || $count !== 1 || preg_match($pattern, $source)) {
            throw new RuntimeException('Invalid or non-idempotent guard: ' . $pattern);
        }
    }
    token_get_all('<?php ' . $source, TOKEN_PARSE);
    // Each original expression must now be guarded by null coalescing.
    if (substr_count($source, '??') < count($file->operation)) {
        throw new RuntimeException('Missing fallback');
    }
}
$header=file_get_contents($root.'/upload/catalog/controller/common/header.php');
token_get_all($header,TOKEN_PARSE);
foreach (array('SeoPolicy::buildHreflangSet(', 'availableAlternateLanguages(', "'information/uni_news_story'", "'information/uni_gallery'", 'finally') as $marker) {
    if (!str_contains($header,$marker)) { throw new RuntimeException('Missing native header integration: '.$marker); }
}
if (count($seen) !== count($targets)) {
    throw new RuntimeException('Missing compatibility target');
}
if (is_file($root . '/bonuses/Settings_Cleaner_Pro_v1.0.0.ocmod.zip') ||
    !is_file($root . '/bonuses/Settings_Cleaner_Pro_v1.1.0.ocmod.zip')) {
    throw new RuntimeException('Duplicate or missing cleaner archive');
}
echo "PASS: optional theme guards, 1.2.0 identity, target structure, native header syntax and unique settings cleaner bonus.\n";
