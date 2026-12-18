<?php
declare(strict_types=1);

$root = dirname(__DIR__);
require $root . '/upload/system/storage/vendor/autoload.php';
require $root . '/upload/system/library/response.php';
require $root . '/upload/system/library/codecart/src/SecurityHeaders.php';

function checkResult(bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}

$response = new Response();
$response->setJsonOutput(['success' => 'Кошик', 'total' => 0]);
checkResult(json_decode($response->getOutput(), true) === ['success' => 'Кошик', 'total' => 0], 'Cart contract');
$response->setJsonOutput(['name' => "A\xFFB"]);
checkResult(json_decode($response->getOutput(), true)['name'] === "A\u{FFFD}B", 'Broken UTF-8');
$response->setJsonOutput(['amount' => INF]);
checkResult($response->getStatusCode() === 500 && json_decode($response->getOutput(), true)['success'] === false, 'JSON failure');

$registry = new class {
    public array $headers = [];
    public string $mode = 'report';
    public function get(string $key) {
        return match ($key) {
            'config', 'response' => $this,
            'codecart_security_headers_status', 'codecart_security_csp_report_only_status' => 1,
            'codecart_security_csp_mode' => $this->mode,
            'codecart_security_csp_report_only_policy' => "default-src 'self'; frame-ancestors 'none'",
            default => null
        };
    }
    public function addHeader(string $header): void { $this->headers[] = $header; }
};
$headers = new CodeCart\Core\SecurityHeaders($registry);
$headers->apply(true);
checkResult(in_array("Content-Security-Policy: frame-ancestors 'self'", $registry->headers, true) &&
    in_array("Content-Security-Policy-Report-Only: default-src 'self'; frame-ancestors 'none'", $registry->headers, true), 'Report-only must remain passive');
$registry->headers = [];
$registry->mode = 'enforce';
$headers->apply(true);
checkResult(in_array('X-Frame-Options: DENY', $registry->headers, true) &&
    in_array("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'", $registry->headers, true), 'Explicit deny must survive');

$xml = simplexml_load_file($root . '/bonus-source/unishop2_compatibility/install.xml');
$view = <<<'TWIG'
<script type="application/ld+json">{"@context": "https://schema.org","@type": "Product","name": "{{ microdata.name }}"}</script>
<script type="application/ld+json">{"@context": "http://schema.org","@type": "BreadcrumbList","itemListElement": [{% for i, breadcrumb in breadcrumbs %}{{ i }}{% endfor %}]}</script>
TWIG;
foreach ($xml->xpath('//file[@path="catalog/view/theme/unishop2/template/product/product.twig"]/operation') as $op) {
    if ((string)$op->search['regex'] === 'true') {
        $view = preg_replace((string)$op->search, (string)$op->add, $view);
    }
}
$twig = new Twig\Environment(new Twig\Loader\ArrayLoader(['product' => $view]), ['strict_variables' => true]);
foreach ([[], ['product'], ['breadcrumbs'], ['product','breadcrumbs']] as $keys) {
    $data = ['microdata' => ['name' => 'Sample'], 'breadcrumbs' => [1]];
    foreach ($keys as $key) { $data['cc_schema_' . $key] = true; }
    $html = $twig->render('product', $data);
    foreach (['product' => 'Product', 'breadcrumbs' => 'BreadcrumbList'] as $key => $type) {
        checkResult(str_contains($html, '"' . $type . '"') !== in_array($key, $keys, true), 'Schema fallback ' . $key);
    }
}
echo "PASS cart JSON, frame policy and theme schema fallbacks\n";
