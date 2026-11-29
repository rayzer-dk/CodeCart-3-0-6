<?php
declare(strict_types=1);
$root = dirname(__DIR__);
require $root . '/upload/system/storage/vendor/autoload.php';
$lock = json_decode(file_get_contents($root . '/composer.lock'), true, 512, JSON_THROW_ON_ERROR);
foreach ($lock['packages'] as $package) {
    $name = $package['name'];
    $actual = \Composer\InstalledVersions::getPrettyVersion($name);
    if (ltrim((string)$actual, 'v') !== ltrim($package['version'], 'v')) {
        throw new RuntimeException("Vendor mismatch: " . $name);
    }
}
echo "PASS: installed production packages match the Composer lock.\n";
