<?php
// Local CI only: reproduce the storefront SEO fallback in upload/.htaccess.
// PHP's built-in development server does not process Apache RewriteRule.
if (PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}
$root = realpath($_SERVER['DOCUMENT_ROOT']);
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$route = ltrim($path, '/');
if (!$root || preg_match('~(?:^|/)\\.{1,2}(?:/|$)|^/?(?:system/storage|storage)(?:/|$)~i', $path)) {
    http_response_code(404);
    exit;
}
if ($route === '' || is_file($root . '/' . $route) || is_dir($root . '/' . $route) ||
    preg_match('~\\.(ico|gif|jpe?g|png|webp|avif|svg|js|css|woff2?|ttf|webmanifest)$~i', $route)) {
    return false;
}
$_GET['_route_'] = $route;
$_REQUEST['_route_'] = $route;
$_SERVER['QUERY_STRING'] = http_build_query($_GET);
$_SERVER['SCRIPT_FILENAME'] = $root . '/index.php';
$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/index.php';
unset($_SERVER['PATH_INFO']);
chdir($root);
require $root . '/index.php';
