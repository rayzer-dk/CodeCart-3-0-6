<?php
declare(strict_types=1);

$root = dirname(__DIR__) . '/upload/';
require $root . 'system/storage/vendor/autoload.php';
require $root . 'system/library/codecart/src/LanguageFlags.php';
require $root . 'system/library/template/twig.php';
use CodeCart\Core\LanguageFlags;

function checkFlag(bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
}
function flagImages(string $html): array {
    $doc = new DOMDocument();
    $doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $images = array();
    foreach ($doc->getElementsByTagName('img') as $image) {
        $images[] = array('src'=>$image->getAttribute('src'), 'svg'=>$image->getAttribute('srcset'));
    }
    return $images;
}
$admin = LanguageFlags::urls($root . 'admin/', false);
$catalog = LanguageFlags::urls($root . 'catalog/', true);
$expected = array('en-gb'=>'gb', 'uk-ua'=>'ua', 'ru-ru'=>'ru', 'da-dk'=>'dk', 'pl-pl'=>'pl', 'de-de'=>'de', 'fr-fr'=>'fr');
checkFlag(count($admin) === count($expected) && count($catalog) === count($expected), 'Only approved individual flags should be bundled');
foreach ($expected as $locale => $country) {
    $url = 'view/javascript/codecart/flags/' . $country . '.svg?v=' . LanguageFlags::VERSION;
    checkFlag($admin[$locale] === $url && $catalog[$locale] === 'catalog/' . $url, 'Unexpected local flag URL: ' . $locale);
    foreach (array('admin','catalog') as $side) {
        $svg = file_get_contents($root . $side . '/view/javascript/codecart/flags/' . $country . '.svg');
        $xml = simplexml_load_string($svg, 'SimpleXMLElement', LIBXML_NONET);
        checkFlag($xml !== false && (string)$xml['viewBox'] === '0 0 640 480', 'Invalid 4:3 SVG: ' . $country);
        checkFlag(!preg_match('/<script|<foreignObject|\son[a-z]+\s*=|\bhref\s*=/i', $svg), 'Unexpected active SVG contents');
        checkFlag(is_file($root . $side . '/view/javascript/codecart/flags/LICENSE.txt'), 'Missing Flag Icons license');
        if (in_array($locale, array('en-gb','uk-ua','ru-ru'), true)) {
            checkFlag(is_file($root . $side . '/language/' . $locale . '/' . $locale . '.png'), 'Legacy module PNG path missing');
        }
    }
}
checkFlag(count(LanguageFlags::packageAssets()) === 16, 'Manifest should cover only the fourteen SVG files and two license notices');
checkFlag(!isset($catalog['es-es']) && !isset($catalog['../../x']), 'Unknown locale must have no SVG mapping');
checkFlag(LanguageFlags::urls($root . 'missing-application', true) === array(), 'Partial update must have PNG fallback');
$languages = array(
    array('code'=>'en-gb', 'name'=>'English', 'href'=>'/en/', 'image'=>'en-gb.png', 'language_id'=>1),
    array('code'=>'uk-ua', 'name'=>'Ukrainian', 'href'=>'/', 'image'=>'uk-ua.png', 'language_id'=>2),
    array('code'=>'ru-ru', 'name'=>'Russian', 'href'=>'', 'image'=>'custom.png', 'language_id'=>3),
    array('code'=>'es-es', 'name'=>'Spanish', 'href'=>'/es/', 'image'=>'es-es.png', 'language_id'=>4),
    array('code'=>'de-de', 'name'=>'German', 'href'=>'/de/', 'image'=>'de-de.png', 'language_id'=>5),
    array('code'=>'pl-pl', 'name'=>'Polish', 'href'=>'/pl/', 'image'=>'pl-pl.png', 'language_id'=>6),
    array('code'=>'fr-fr', 'name'=>'French', 'href'=>'/fr/', 'image'=>'fr-fr.png', 'language_id'=>7)
);
$settings = array('languages'=>$languages, 'code'=>'en-gb', 'action'=>'/language', 'text_language'=>'Language', 'redirect'=>'/');
$twig = new Twig\Environment(new Twig\Loader\FilesystemLoader($root . 'catalog/view/theme/'), array('autoescape'=>false));
foreach (array('default', 'codecart') as $theme) {
    $path = $theme . '/template/common/language.twig';
    $images = flagImages($twig->render($path, $settings + array('codecart_language_flags'=>$catalog)));
    checkFlag(count($images) === 8 && $images[0]['svg'] === $catalog['en-gb'] . ' 1x', 'Selected storefront flag missing');
    checkFlag($images[1]['svg'] === $catalog['en-gb'] . ' 1x' && $images[2]['svg'] === $catalog['uk-ua'] . ' 1x', 'Enabled language flags missing');
    checkFlag($images[3]['svg'] === '' && $images[3]['src'] === 'catalog/language/ru-ru/ru-ru.png', 'Custom flag behavior changed');
    checkFlag($images[4]['svg'] === '' && $images[4]['src'] === 'catalog/language/es-es/es-es.png', 'Unknown language PNG behavior changed');
    foreach (array('de-de','pl-pl','fr-fr') as $index => $locale) {
        checkFlag($images[5+$index]['svg'] === $catalog[$locale] . ' 1x', 'Optional European language flag missing: ' . $locale);
    }
    checkFlag(!str_contains(json_encode($images), 'dk.svg'), 'Unused Danish flag selected');
    checkFlag(flagImages($twig->render($path, $settings))[0]['svg'] === '', 'Legacy Twig renderer without SVG mapping must use original PNG');
    checkFlag(flagImages($twig->render($path, array_replace($settings,array('languages'=>array($languages[0]))))) === array(), 'One storefront language must not request flag assets');
}
// Verify that the native template adapter injects its map without controller data.
$cache = sys_get_temp_dir() . '/codecart-flag-templates-' . bin2hex(random_bytes(6));
mkdir($cache, 0700, true);
define('DIR_APPLICATION', $root . 'catalog/');
define('DIR_TEMPLATE', $root . 'catalog/view/theme/');
define('DIR_CACHE', $cache . '/');
try {
    $adapter = new Template\Twig();
    foreach ($settings as $key => $value) { $adapter->set($key, $value); }
    foreach (array('default', 'codecart') as $theme) {
        $images = flagImages($adapter->render($theme . '/template/common/language'));
        checkFlag($images[0]['svg'] === $catalog['en-gb'] . ' 1x', 'Native adapter did not inject catalog flag map');
    }
} finally {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($cache, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $file) { if ($file->isDir()) { rmdir($file->getPathname()); } else { unlink($file->getPathname()); } }
    rmdir($cache);
}
// Check the actual per-admin interface switcher and translated product tabs.
$adminTwig = new Twig\Environment(new Twig\Loader\FilesystemLoader($root . 'admin/view/template/'), array('autoescape'=>false));
$options = array_map(static function (array $language): array {
    return $language + array('flag'=>'language/' . $language['code'] . '/' . $language['code'] . '.png');
}, array_slice($languages, 0, 2));
$header = $adminTwig->render('common/header.twig', array('logged'=>true, 'language_options'=>$options, 'language_current'=>'en-gb', 'language_current_flag'=>$options[0]['flag'], 'language_action'=>'/admin/language', 'codecart_language_flags'=>$admin));
checkFlag(str_contains($header, 'ccp-admin-language-menu'), 'Admin selector not rendered');
$images = flagImages($header);
checkFlag(count(array_filter($images, static fn(array $i): bool => $i['svg'] === $admin['en-gb'] . ' 1x')) === 2, 'Admin selected and option flag missing');
checkFlag(count(array_filter($images, static fn(array $i): bool => $i['svg'] === $admin['uk-ua'] . ' 1x')) === 1, 'Admin Ukrainian flag missing');
$options[0]['flag'] = 'language/en-gb/custom.png';
$customHeader = $adminTwig->render('common/header.twig', array('logged'=>true, 'language_options'=>$options, 'language_current'=>'en-gb', 'language_current_flag'=>$options[0]['flag'], 'language_action'=>'/admin/language', 'codecart_language_flags'=>$admin));
$customImages = flagImages($customHeader);
checkFlag(count(array_filter($customImages, static fn(array $i): bool => $i['src'] === 'language/en-gb/custom.png' && $i['svg'] === '')) === 2, 'Custom interface flag overridden');

// Syntax validation for every native template that references the local SVG map.
$checked = 0;
foreach (array('admin/view/template/', 'catalog/view/theme/') as $dir) {
    $env = new Twig\Environment(new Twig\Loader\FilesystemLoader($root . $dir));
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . $dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if ($file->getExtension() !== 'twig') { continue; }
        $source = file_get_contents($file->getPathname());
        if (!str_contains($source, 'codecart_language_flags')) { continue; }
        $name = substr($file->getPathname(), strlen($root . $dir));
        $env->parse($env->tokenize(new Twig\Source($source, $name)));
        $checked++;
    }
}
checkFlag($checked >= 50, 'Native template coverage unexpectedly decreased');
echo 'PASS: seven local flags, legacy PNG and custom languages, partial deployment, active storefront forms, interface selector, and ' . $checked . ' Twig templates.' . PHP_EOL;
