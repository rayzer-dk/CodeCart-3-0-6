<?php
declare(strict_types=1);
// Real templates + minimal synthetic OCMOD insertions reproducing the shapes
// observed in a deployed store. No customer data or third-party code is stored.
$root = dirname(__DIR__) . '/upload/';
require_once $root . 'system/storage/vendor/autoload.php';

function checkColumns(string $source, array $data, array $expected): void {
    $twig = new \Twig\Environment(new \Twig\Loader\ArrayLoader(['list' => $source]), ['autoescape' => false]);
    $doc = new DOMDocument();
    $doc->loadHTML('<?xml encoding="UTF-8">' . $twig->render('list', $data), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($doc);
    $table = $xpath->query('//table[contains(concat(" ",normalize-space(@class)," ")," cc-quality-table ")]')->item(0);
    if (!$table) { throw new RuntimeException('Missing catalog table'); }
    $heads = $xpath->query('./thead/tr[1]/td', $table);
    $rows = $xpath->query('./tbody/tr', $table);
    if ($heads->length !== count($expected) || $rows->length !== 1) {
        throw new RuntimeException('Unexpected table shape');
    }
    $cells = $xpath->query('./td', $rows->item(0));
    if ($cells->length !== $heads->length) {
        throw new RuntimeException('Header/body column mismatch: ' . $heads->length . '/' . $cells->length);
    }
    foreach ($expected as $index => $value) {
        if ($value !== null && !str_contains($cells->item($index)->textContent, $value)) {
            throw new RuntimeException('Wrong content under column ' . $index . ': ' . $value);
        }
    }
    if ($xpath->query('.//a[contains(@class,"btn")]', $cells->item($cells->length - 1))->length < 2) {
        throw new RuntimeException('Action buttons not in final column');
    }
}
function insertBeforeOnce(string $source, string $anchor, string $addition): string {
    if (substr_count($source, $anchor) !== 1) {
        throw new RuntimeException('Missing or ambiguous legacy OCMOD anchor: ' . $anchor);
    }
    return str_replace($anchor, $addition . $anchor, $source);
}
function insertAfterOnce(string $source, string $anchor, string $addition): string {
    if (substr_count($source, $anchor) !== 1) {
        throw new RuntimeException('Missing or ambiguous legacy OCMOD anchor: ' . $anchor);
    }
    return str_replace($anchor, $anchor . $addition, $source);
}
$product = file_get_contents($root . 'admin/view/template/catalog/product_list.twig');
$blog = file_get_contents($root . 'admin/view/template/blog/article_list.twig');
$data = ['header'=>'', 'footer'=>'', 'column_left'=>'', 'sort'=>'pd.name', 'order'=>'ASC', 'selected'=>[],
    'column_image'=>'Image', 'column_name'=>'Name', 'column_model'=>'Model', 'column_price'=>'Price',
    'column_quantity'=>'Quantity', 'column_status'=>'Status', 'column_noindex'=>'Index',
    'column_date_added'=>'Date', 'column_viewed'=>'Views', 'column_action'=>'Actions', 'tree_sort'=>'Order',
    'products'=>[['product_id'=>1,'name'=>'Fixture product','model'=>'SKU-123','price'=>'200','quantity'=>7,'status'=>'Enabled','noindex'=>'Indexed','image'=>'fixture.png','href_shop'=>'/product','edit'=>'/edit']],
    'articles'=>[['article_id'=>2,'name'=>'Fixture article','sort_order'=>0,'status'=>'Enabled','noindex'=>'Indexed','date_added'=>'2026-01-01','image'=>'fixture.png','href_shop'=>'/article','edit'=>'/edit','viewed'=>42]]];
checkColumns($product, $data, [null,null,'Fixture product','SKU-123','200','7','Enabled','Indexed',null]);
$photoHead = '<td class="text-center">{{ column_image }}</td>';
$photoRow = '<td class="text-center">{% if product.image %} <img src="{{ product.image }}" alt="{{ product.name }}" class="img-thumbnail" /> {% else %} <span class="img-thumbnail list"><i class="fa fa-camera fa-2x"></i></span> {% endif %}</td>';
$product = insertAfterOnce($product, $photoHead, '<td class="text-center"><span class="ccimp-photo-quality-refresh">Photos</span></td>');
$product = insertAfterOnce($product, $photoRow, '<td class="text-center"><span class="ccimp-photo-overview">3 photos</span></td>');
checkColumns($product, $data, [null,null,'3 photos','Fixture product','SKU-123','200','7','Enabled','Indexed',null]);

checkColumns($blog, $data, [null,null,'Fixture article',null,'Enabled','Indexed','2026-01-01','42',null]);
$target = 'admin/view/template/blog/article_list.twig';
$viewHeader = '<td class="text-right ccp-aw-blog-views-column">Views</td>';
$viewRow = '<td class="text-right ccp-aw-blog-views-column">{{ article.viewed }}</td>';
require_once $root . 'system/library/codecart/src/AdminTableAudit.php';
foreach ([$viewHeader, $viewRow] as $legacyCell) {
    if (!\CodeCart\Core\AdminTableAudit::nativeBlogViewsSatisfies($target, $blog, $legacyCell, 'before', false)
        || !\CodeCart\Core\AdminTableAudit::nativeBlogViewsSatisfies($target, $blog, $legacyCell.'$1', '', true)) {
        throw new RuntimeException('Legacy views insertion would duplicate native column');
    }
}
if (\CodeCart\Core\AdminTableAudit::nativeBlogViewsSatisfies($target, $blog, $viewHeader . '<td>Other feature</td>', 'before', false)) {
    throw new RuntimeException('Unrelated extra columns must not be suppressed');
}
checkColumns($blog, $data, [null,null,'Fixture article',null,'Enabled','Indexed','2026-01-01','42',null]);

// Older Article Writer builds must not insert a second views header or
// increment an already-correct empty-state colspan.
if (preg_match('~<td\s+class="text-right(?:\s+[^"]*)?">\s*\{\{\s*column_action\s*\}\}\s*</td>~', $blog)
    || preg_match('~<td\s+class="text-center"\s+colspan="([0-9]+)">\s*\{\{\s*text_no_results\s*\}\}\s*</td>~', $blog)) {
    throw new RuntimeException('Legacy views insertion anchors still target the native blog');
}
$store = file_get_contents($root . 'admin/view/template/setting/store_list.twig');
$twig = new \Twig\Environment(new \Twig\Loader\ArrayLoader(['store' => $store]), ['autoescape' => false]);
$html = $twig->render('store', ['stores'=>[['store_id'=>0, 'name'=>'Example shop', 'default_label'=>'(Default)', 'url'=>'/','edit'=>'/edit']], 'selected'=>[]]);
$doc = new DOMDocument();
$doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
$xpath = new DOMXPath($doc);
$cell = $xpath->query('//form[@id="form-store"]//tbody/tr/td[2]')->item(0);
if (!$cell || $cell->textContent !== "Example shop\u{00a0}(Default)") {
    throw new RuntimeException('Default store label must retain an explicit separator');
}
echo "PASS: native and modified catalog/blog tables retain aligned headers, data and actions; store label spacing.\n";
