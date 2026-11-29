<?php
declare(strict_types=1);

$root = dirname(__DIR__);
require_once $root . '/upload/system/helper/HTMLPurifier/Bootstrap.php';
require_once $root . '/upload/system/helper/HTMLPurifier.autoload.php';

$config = HTMLPurifier_Config::createDefault();
$config->set('Cache.DefinitionImpl', null);
$purifier = new HTMLPurifier($config);
if (HTMLPurifier::VERSION !== '4.19.1' || $config->version !== HTMLPurifier::VERSION) {
    throw new RuntimeException('HTML Purifier version mismatch');
}
if ($purifier->purify(null) !== '' || $purifier->purify(123) !== '123') {
    throw new RuntimeException('Non-string input compatibility regression');
}
$clean = $purifier->purify('<p>Safe text</p><script>alert(1)</script><a href="javascript:alert(1)">Link</a>');
if (!str_contains($clean, '<p>Safe text</p>') ||
    preg_match('/<script|javascript:/i', $clean)) {
    throw new RuntimeException('HTML sanitization regression');
}
echo "PASS: HTML Purifier 4.19.1, scalar handling and unsafe HTML filtering.\n";
