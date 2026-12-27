<?php
// Verify the Core / Compatibility / About system table agrees with bundled versions.
declare(strict_types=1);

$root = dirname(__DIR__);
$controller = (string)file_get_contents($root . '/upload/admin/controller/tool/codecart_core.php');
$lock = json_decode((string)file_get_contents($root . '/composer.lock'), true);
$packages = [];
foreach (($lock['packages'] ?? []) as $package) {
    $packages[$package['name']] = ltrim((string)$package['version'], 'v');
}
$issues = [];
$locked = [
    'Guzzle' => ['guzzlehttp/guzzle', '8.9.1'],
    'Guzzle Promises' => ['guzzlehttp/promises', '3.3.0'],
    'Guzzle PSR-7' => ['guzzlehttp/psr7', '3.8.0'],
    'Symfony Filesystem' => ['symfony/filesystem', '7.4.27'],
    'Symfony Polyfill PHP 8.2' => ['symfony/polyfill-php82', '1.43.0'],
];
$rows = [
    'Flag Icons' => '7.10.0',
    'jQuery' => '3.8.0 (Bootstrap 3 compatible)',
    'jQuery Migrate' => '3.6.0',
    'PSR HTTP Client' => '1.0.3',
    'PSR HTTP Factory' => '1.1.0',
    'PSR HTTP Message' => '2.0',
    'getallheaders' => '3.0.3',
    'Moment.js' => 'CodeCart DateTimePicker 1.9.1',
    'DateTimePicker' => 'CodeCart DateTimePicker 1.9.1',
    'Flot' => 'CodeCart SVG Chart 1.2.1 (Flot removed)',
    'jQVMap' => 'CodeCart SVG World Map 1.1.0 (jQVMap removed)',
];
foreach ($locked as $component => [$package, $expected]) {
    if (($packages[$package] ?? '') !== $expected) {
        $issues[] = $package . ' differs from composer.lock expected version ' . $expected;
    }
    $rows[$component] = $expected;
}
foreach ($rows as $component => $expected) {
    $re = "~array\('component'=>'" . preg_quote($component, '~') . "',[^\r\n]*'codecart'=>'([^']+)'~";
    if (!preg_match($re, $controller, $m) || $m[1] !== $expected) {
        $issues[] = 'Stale Core About row: ' . $component;
    }
}
// Compare every displayed Composer library, not just the previously changed subset.
$componentPackages = [
    'Guzzle'=>'guzzlehttp/guzzle', 'Guzzle Promises'=>'guzzlehttp/promises',
    'Guzzle PSR-7'=>'guzzlehttp/psr7', 'Twig'=>'twig/twig',
    'League URI'=>'league/uri', 'League URI Interfaces'=>'league/uri-interfaces',
    'PSR HTTP Client'=>'psr/http-client', 'PSR HTTP Factory'=>'psr/http-factory',
    'PSR HTTP Message'=>'psr/http-message', 'getallheaders'=>'ralouphie/getallheaders',
    'scssphp'=>'scssphp/scssphp', 'scssphp Source Span'=>'scssphp/source-span',
    'Symfony Deprecation Contracts'=>'symfony/deprecation-contracts',
    'Symfony Filesystem'=>'symfony/filesystem', 'Symfony Polyfill Ctype'=>'symfony/polyfill-ctype',
    'Symfony Polyfill Mbstring'=>'symfony/polyfill-mbstring',
    'Symfony Polyfill PHP 8.0'=>'symfony/polyfill-php80',
    'Symfony Polyfill PHP 8.2'=>'symfony/polyfill-php82'
];
$listed = [];
$metadata = json_decode((string)file_get_contents($root . '/THIRD_PARTY_DEPENDENCIES.json'), true);
foreach ($metadata['packages'] ?? [] as $package) {
    $listed[$package['name']] = ltrim((string)$package['version'], 'v');
}
ksort($listed);
ksort($packages);
if ($listed !== $packages) { $issues[] = 'Third-party inventory differs from Composer lock'; }
foreach ($componentPackages as $component => $package) {
    $expected = $packages[$package] ?? '';
    if ($component === 'scssphp') { $expected .= ' manual / CLI only'; }
    $re = "~array\\('component'=>'" . preg_quote($component, '~') . "',[^\\r\\n]*'codecart'=>'([^']+)'~";
    if (!isset($packages[$package]) || !preg_match($re, $controller, $m) || $m[1] !== $expected) {
        $issues[] = 'Composer/About version mismatch: ' . $component;
    }
}
$frontend = json_decode((string)file_get_contents($root . '/package.json'), true)['devDependencies'] ?? [];
$compressor = (string)file_get_contents($root . '/tools/build_theme_css.sh');
$tools = ['Vite'=>$frontend['vite'] ?? '', 'Vitest'=>$frontend['vitest'] ?? '', 'Playwright'=>$frontend['@playwright/test'] ?? ''];
foreach (['Terser'=>'terser', 'Lightning CSS CLI'=>'lightningcss-cli'] as $label => $binary) {
    if (!preg_match('~(?:^|\\s)' . preg_quote($binary, '~') . '@([0-9]+\\.[0-9]+\\.[0-9]+)(?=\\s|$)~m', $compressor, $m)) {
        $issues[] = 'Missing pinned compressor: ' . $label;
    } else { $tools[$label] = $m[1]; }
}
foreach ($tools as $label => $version) {
    $re = "~array\\('component'=>'" . preg_quote($label, '~') . "',[^\\r\\n]*'codecart'=>'([^']+)'~";
    if ($version === '' || !preg_match($re, $controller, $m) || $m[1] !== $version . ' / ') {
        $issues[] = 'Build tool/About version mismatch: ' . $label;
    }
}
foreach (['admin','catalog'] as $side) {
    $base = $root . '/upload/' . $side . '/view/javascript/jquery/';
    $loader = (string)file_get_contents($base . 'jquery-2.1.1.min.js');
    foreach (['jquery-3.8.0.min.js','jquery-migrate-3.6.0.min.js'] as $file) {
        if (!is_file($base . $file) || !str_contains($loader, $file)) {
            $issues[] = $side . ' legacy shim must load ' . $file;
        }
    }
}
foreach (['uk-ua','ru-ru','en-gb'] as $locale) {
    $text = (string)file_get_contents($root . '/upload/admin/language/' . $locale . '/tool/codecart_core.php');
    foreach (['Guzzle 8.9.1','jQuery 3.8.0','Migrate 3.6.0','DateTimePicker 1.9.1','Flot 4.2.6','jQVMap 1.5.1'] as $value) {
        if (!str_contains($text, $value)) {
            $issues[] = $locale . ' missing updated ' . $value;
        }
    }
    foreach (['cmp_flot_legacy','cmp_jqvmap_legacy','cmp_datepicker_legacy','cmp_jquery_compat'] as $key) {
        if (!str_contains($text, "\x24" . "_['" . $key . "']")) {
            $issues[] = $locale . ' missing translation key ' . $key;
        }
    }
}
if ($issues) {
    fwrite(STDERR, implode(PHP_EOL, $issues) . PHP_EOL);
    exit(1);
}
echo "PASS: Core About versions, Composer lock, legacy loaders and locales are synchronized." . PHP_EOL;
