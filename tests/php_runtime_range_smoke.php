<?php
declare(strict_types=1);
$root = dirname(__DIR__);
function runtimeRangeCheck(bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
}
function rangeSource(string $path): string {
    return (string)file_get_contents(dirname(__DIR__) . '/' . $path);
}
$constraint = '>=8.2 <8.7';
$composer = json_decode(rangeSource('composer.json'), true, 512, JSON_THROW_ON_ERROR);
$lock = json_decode(rangeSource('composer.lock'), true, 512, JSON_THROW_ON_ERROR);
runtimeRangeCheck($composer['require']['php'] === $constraint && $lock['platform']['php'] === $constraint, 'Composer PHP range');
runtimeRangeCheck($composer['config']['platform']['php'] === '8.2.0', 'Preserve PHP 8.2 dependency baseline');
foreach (['upload/install/index.php', 'upload/install/cli_install.php'] as $path) {
    runtimeRangeCheck(str_contains(rangeSource($path), 'PHP_VERSION_ID < 80200 || PHP_VERSION_ID >= 80700'), $path . ': installer runtime gate');
}
foreach ([
    'upload/install/controller/install/step_2.php',
    'upload/install/controller/upgrade/upgrade.php',
    'upload/admin/controller/tool/codecart_core.php',
    'upload/system/library/codecart/src/DashboardHealth.php',
    'upload/system/library/codecart/src/RuntimeDiagnostics.php'
] as $path) {
    $source = rangeSource($path);
    runtimeRangeCheck(str_contains($source, "'8.2.0'") && str_contains($source, "'8.7.0'"), $path . ': runtime bounds');
    runtimeRangeCheck(!preg_match("~version_compare\\([^;\\n]*['\"]8\\.6\\.0['\"]\\s*,\\s*['\"](?:<|>=)['\"]~", $source), $path . ': obsolete upper bound');
}
$builds = [];
foreach (['upload/index.php','upload/admin/index.php','upload/cli.php','upload/cron.php','upload/install/index.php'] as $path) {
    $source = rangeSource($path);
    runtimeRangeCheck(preg_match("~CODECART_PACKAGE_BUILD'\\s*,\\s*'([0-9]\\.[0-9]\\.[0-9])'~", $source, $m) === 1, $path . ': release build');
    $builds[] = $m[1];
}
runtimeRangeCheck(count(array_unique($builds)) === 1, 'Entry point build mismatch');
foreach (['en-gb','uk-ua','ru-ru'] as $locale) {
    foreach (['install/step_2.php','upgrade/upgrade.php'] as $page) {
        $source = rangeSource('upload/install/language/' . $locale . '/' . $page);
        runtimeRangeCheck(str_contains($source, '8.6.'), $locale . '/' . $page . ': version message');
    }
    runtimeRangeCheck(str_contains(rangeSource('upload/admin/language/' . $locale . '/tool/codecart_core.php'), 'PHP 8.2–8.6'), $locale . ': admin runtime label');
}
runtimeRangeCheck(str_contains(rangeSource('phpcs.phpcompatibility.xml.dist'), 'value="8.2-8.6"'), 'PHPCompatibility range');
runtimeRangeCheck(!str_contains(rangeSource('upload/install/opencart.sql'), 'PHP 8.1–8.5'), 'Seed article PHP range');
runtimeRangeCheck(!str_contains(rangeSource('upload/install/opencart.sql'), 'PHP 8.1–8.3'), 'Seed article recommended PHP range');
echo "PASS: PHP range and package build consistent in installation, upgrade/repair, diagnostics and locales.\n";
