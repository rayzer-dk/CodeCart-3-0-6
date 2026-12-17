<?php
declare(strict_types=1);
$root = dirname(__DIR__).'/upload/';
require_once $root.'system/library/codecart/migration.php';
$schema = json_decode(file_get_contents($root.'system/config/codecart_schema.json'), true, 512, JSON_THROW_ON_ERROR);
$expected = \CodeCart\Migration::VERSION;
if (($schema['version'] ?? '') !== $expected) {
    throw new RuntimeException('Schema registry and migration marker differ');
}
$publicEntry=file_get_contents($root.'index.php');
if (!preg_match("~define\\('CODECART_PACKAGE_BUILD', '([0-9.]+)'\\);~",$publicEntry,$package)) {
    throw new RuntimeException('Missing package build in storefront');
}
foreach (['index.php','admin/index.php','install/index.php','cli.php','cron.php'] as $entry) {
    $source = file_get_contents($root.$entry);
    foreach (['VERSION' => $expected, 'CODECART_BUILD' => $expected, 'CODECART_BASE' => 'CodeCart PRO '.$expected, 'CODECART_PACKAGE_BUILD'=>$package[1]] as $constant => $value) {
        if (!str_contains($source, "define('".$constant."', '".$value."');")) {
            throw new RuntimeException($entry.' has inconsistent '.$constant);
        }
    }
}
$sql = file_get_contents($root.'install/opencart.sql');
if (!str_contains($sql, "(0, 'codecart_core', 'codecart_core_schema_version', '".$expected."', 0)")) {
    throw new RuntimeException('Fresh install schema marker differs');
}
echo "PASS: active core, schema, installer, CLI and cron versions are consistent.\n";
