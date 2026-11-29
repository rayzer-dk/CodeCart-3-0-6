<?php
declare(strict_types=1);
$root = dirname(__DIR__);
$xml = simplexml_load_file($root . '/bonus-source/unishop2_compatibility/install.xml');
if (!$xml || (string)$xml->code !== 'unishop2_compatibility_pro_100' || (string)$xml->version !== '1.0.3') {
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
foreach ($xml->file as $file) {
    $path = (string)$file['path'];
    $source = $fixtures[$path] ?? throw new RuntimeException('Unexpected target');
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
if (is_file($root . '/bonuses/Settings_Cleaner_Pro_v1.0.0.ocmod.zip') ||
    !is_file($root . '/bonuses/Settings_Cleaner_Pro_v1.1.0.ocmod.zip')) {
    throw new RuntimeException('Duplicate or missing cleaner archive');
}
echo "PASS: optional theme guards and unique settings cleaner bonus.\n";
