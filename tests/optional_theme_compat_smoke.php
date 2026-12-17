<?php
declare(strict_types=1);
$root = dirname(__DIR__);
$xml = simplexml_load_file($root . '/bonus-source/unishop2_compatibility/install.xml');
if (!$xml || (string)$xml->code !== 'unishop2_compatibility_pro_100' || (string)$xml->version !== '1.0.7') {
    throw new RuntimeException('Compatibility modification identity changed');
}
$fixtures = [
    'catalog/controller/extension/module/uni_new_data.php' => <<<'PHP'
$values = [$uniset[$lang_id]['quick_order_icon'], $uniset[$lang_id]['quick_order_title'], $uniset['catalog']['rating']['type'], $uniset['catalog']['price_cart_in_one_line'], $uniset['qty_switch']['type']];
PHP,
    'catalog/model/extension/module/uni_new_data.php' => <<<'PHP'
$values = [$uniset[$lang_id]['quick_order_icon'], $uniset[$lang_id]['quick_order_title'], $uniset['quick_order']['status'], $uniset['stock_indicator']['show_on_pages'], $uniset['cart_btn']['normal']['icon'][$lang_id], $uniset['cart_btn']['normal']['text'][$lang_id], $uniset['cart_btn']['outstock']['icon'][$lang_id], $uniset['cart_btn']['outstock']['text'][$lang_id], $uniset['cart_btn']['outstock']['status']];
PHP,
];
$targets = [
    'catalog/controller/extension/module/uni_new_data.php' => 5,
    'catalog/model/extension/module/uni_new_data.php' => 9,
    'catalog/controller/common/header.php' => 6,
    'catalog/view/theme/unishop2/template/common/header.twig' => 1,
    'catalog/view/theme/unishop2/template/common/language.twig' => 3,
    'catalog/controller/extension/feed/uni_news_sitemap.php' => 5,
    'catalog/controller/information/uni_news_story.php' => 1,
    'catalog/view/theme/unishop2/template/product/product.twig|catalog/view/theme/unishop2/template/product/category.twig|catalog/view/theme/unishop2/template/blog/article.twig' => 1,
];
$seen = [];
foreach ($xml->file as $file) {
    $path = (string)$file['path'];
    if (!isset($targets[$path]) || isset($seen[$path]) || count($file->operation) !== $targets[$path]) {
        throw new RuntimeException('Unexpected compatibility target or operation count: ' . $path);
    }
    $seen[$path] = true;
    if (!isset($fixtures[$path])) {
        if ($path === 'catalog/controller/common/header.php') {
            $source = file_get_contents($root . '/upload/' . $path);
            foreach ($file->operation as $operation) {
                $search = (string)$operation->search;
                $add = (string)$operation->add;
                $position = (string)$operation->add['position'];
                if (substr_count($source, $search) !== 1 || !in_array($position, ['before', 'replace'], true)) {
                    throw new RuntimeException('Invalid native header anchor: ' . $search);
                }
                $source = str_replace($search, $position === 'before' ? $add . "\n" . $search : $add, $source);
            }
            token_get_all($source, TOKEN_PARSE);
            if (!str_contains($source, 'finally') || !str_contains($source, "'information/uni_news_story'")) {
                throw new RuntimeException('Missing news route or language restoration');
            }
        } else {
            // Proprietary theme files are not shipped with Core. Check the
            // optional operations' structure without claiming a live theme test.
            foreach ($file->operation as $operation) {
                $search = (string)$operation->search;
                if ($search === '' || (string)$operation->add === '' ||
                    !in_array((string)$operation->add['position'], ['before', 'replace'], true)) {
                    throw new RuntimeException('Invalid optional theme operation: ' . $path);
                }
                if ((string)$operation->search['regex'] === 'true' && @preg_match($search, '') === false) {
                    throw new RuntimeException('Invalid optional theme regex: ' . $path);
                }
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
if (count($seen) !== count($targets)) {
    throw new RuntimeException('Missing compatibility target');
}
if (is_file($root . '/bonuses/Settings_Cleaner_Pro_v1.0.0.ocmod.zip') ||
    !is_file($root . '/bonuses/Settings_Cleaner_Pro_v1.1.0.ocmod.zip')) {
    throw new RuntimeException('Duplicate or missing cleaner archive');
}
echo "PASS: optional theme guards, 1.0.7 identity, target structure, native header syntax and unique settings cleaner bonus.\n";
