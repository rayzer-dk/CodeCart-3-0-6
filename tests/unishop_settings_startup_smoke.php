<?php
require_once dirname(__DIR__) . '/upload/system/library/codecart/src/CompatibilityAdapterInterface.php';
require_once dirname(__DIR__) . '/upload/system/library/codecart/src/Unishop2Compatibility.php';

use CodeCart\Core\Unishop2Compatibility;

function requireSettingsTest(bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}

$root = sys_get_temp_dir() . '/cc-uni-settings-' . bin2hex(random_bytes(8));
define('DIR_APPLICATION', $root . '/');
mkdir($root . '/model/setting', 0700, true);
file_put_contents($root . '/model/setting/uni_settings.php', '<?php // Vendor model fixture');
function fixture(array $values, string $route = '', bool $fail = false): object {
    $config = new class($values) {
        public function __construct(public array $values) {}
        public function get($key) { return $this->values[$key] ?? null; }
        public function has($key) { return isset($this->values[$key]); }
        public function set($key, $value) { $this->values[$key] = $value; }
    };
    $log = new class {
        public array $messages = array();
        public function write($message) { $this->messages[] = $message; }
    };
    $registry = new class {
        public array $data = array();
        public function get($key) { return $this->data[$key] ?? null; }
        public function has($key) { return isset($this->data[$key]); }
        public function set($key, $value) { $this->data[$key] = $value; }
    };
    $registry->set('config', $config);
    $registry->set('log', $log);
    $registry->set('request', (object)array('get'=>array('route'=>$route)));
    $model = new class($config, $fail) {
        public int $calls = 0;
        public function __construct(private $config, private bool $fail) {}
        public function getSetting() {
            $this->calls++;
            if ($this->fail) { throw new RuntimeException('Fixture model failure'); }
            $this->config->set('config_unishop2', array('store'=>$this->config->get('config_store_id'), 'catalog'=>array('rating'=>array('type'=>1))));
        }
    };
    $loader = new class($registry, $model) {
        public int $calls = 0;
        public function __construct(private $registry, private $model) {}
        public function model($route) {
            requireSettingsTest($route === 'setting/uni_settings', 'Unexpected model route');
            $this->calls++;
            $this->registry->set('model_setting_uni_settings', $this->model);
        }
    };
    $registry->set('load', $loader);
    return $registry;
}
try {
    $enabled = array('config_theme'=>'unishop2','theme_unishop2_status'=>1,'config_store_id'=>7);
    $r = fixture($enabled);
    Unishop2Compatibility::initializeSettings($r);
    Unishop2Compatibility::initializeSettings($r);
    requireSettingsTest($r->get('load')->calls === 1, 'Exactly one vendor model load');
    requireSettingsTest($r->get('model_setting_uni_settings')->calls === 1, 'Exactly one vendor settings call');
    requireSettingsTest($r->get('config')->get('config_unishop2')['store'] === 7, 'Current store preserved');
    requireSettingsTest((new Unishop2Compatibility($r))->active(), 'Adapter becomes active');
    $r = fixture($enabled + array('config_unishop2'=>array('existing'=>true)));
    Unishop2Compatibility::initializeSettings($r);
    requireSettingsTest($r->get('load')->calls === 0 && $r->get('config')->get('config_unishop2') === array('existing'=>true), 'Existing OCMOD settings preserved');
    foreach (array(array('config_theme'=>'default'), array('config_theme'=>'unishop2','theme_unishop2_status'=>0)) as $values) {
        $r = fixture($values);
        Unishop2Compatibility::initializeSettings($r);
        requireSettingsTest($r->get('load')->calls === 0, 'Inactive theme must not load vendor model');
    }
    $r = fixture($enabled, 'cron/health');
    Unishop2Compatibility::initializeSettings($r);
    requireSettingsTest($r->get('load')->calls === 0, 'Cron should not initialize storefront theme');
    $r = fixture($enabled, '', true);
    Unishop2Compatibility::initializeSettings($r);
    Unishop2Compatibility::initializeSettings($r);
    requireSettingsTest($r->get('load')->calls === 1 && count($r->get('log')->messages) === 1, 'Failed initialization attempted and logged once');
    requireSettingsTest($r->get('config')->get('config_unishop2') === null, 'No fabricated settings on failure');
    unlink($root . '/model/setting/uni_settings.php');
    $r = fixture($enabled);
    Unishop2Compatibility::initializeSettings($r);
    requireSettingsTest($r->get('load')->calls === 0 && count($r->get('log')->messages) === 1, 'Missing vendor model handled');
    $catalog = file_get_contents(dirname(__DIR__) . '/upload/system/config/catalog.php');
    requireSettingsTest(strpos($catalog, "'startup/startup',") < strpos($catalog, "'startup/codecart_compatibility',"), 'Fallback follows vendor startup');
    requireSettingsTest(strpos($catalog, "'startup/codecart_compatibility',") < strpos($catalog, "'startup/seo_url',"), 'Settings available before SEO and rendering');
    $r = fixture($enabled + array('config_unishop2'=>array('existing'=>true)));
    $compat = new Unishop2Compatibility($r);
    $links = array('toplinks'=>array(
        array('link'=>'en/about_us_en','title'=>'About'),
        array('link'=>'index.php?route=information/contact','title'=>'Contact'),
        array('link'=>'https://example.net/page'), array('link'=>'/en/other'),
        array('link'=>'#faq'), array('link'=>'?currency=DKK'), array('link'=>'mailto:shop@example.net'),
        array('link'=>'//example.net/page'), array('link'=>'../other'), array('link'=>'bad\\path')
    ));
    $formatted = $compat->normalizeNavigationLinks('common/header', $links, 'https://shop.example.net/store/');
    requireSettingsTest($formatted['toplinks'][0]['link'] === 'https://shop.example.net/store/en/about_us_en', 'Relative custom header URL made absolute using store base');
    requireSettingsTest($formatted['toplinks'][1]['link'] === 'https://shop.example.net/store/index.php?route=information/contact', 'Internal route and query preserved');
    requireSettingsTest(array_slice($formatted['toplinks'], 2) === array_slice($links['toplinks'], 2), 'Absolute, root-relative, fragments, external schemes and ambiguous paths unchanged');
    requireSettingsTest($formatted['toplinks'][0]['title'] === 'About', 'Navigation title unchanged');
    $footer = array('footer_columns'=>array(1=>array('links'=>array(array('href'=>'en/en-contact-us','title'=>'Contact'))),2=>array('links'=>array(array('href'=>'/en/already-safe')))));
    $formatted = $compat->normalizeNavigationLinks('common/footer', $footer, 'https://shop.example.net/');
    requireSettingsTest($formatted['footer_columns'][1]['links'][0]['href'] === 'https://shop.example.net/en/en-contact-us', 'Relative footer URL normalized');
    requireSettingsTest($formatted['footer_columns'][2] === $footer['footer_columns'][2], 'Existing root relative URL unchanged');
    requireSettingsTest($compat->normalizeNavigationLinks('product/product', $links, 'https://shop.example.net/') === $links, 'Unrelated view unaffected');
    requireSettingsTest($compat->normalizeNavigationLinks('common/header', $links, 'javascript:bad') === $links, 'Invalid base ignored');
    $inactive = new Unishop2Compatibility(fixture(array('config_theme'=>'default')));
    requireSettingsTest($inactive->normalizeNavigationLinks('common/header', $links, 'https://shop.example.net/') === $links, 'Other themes unaffected');
    requireSettingsTest(strpos($catalog, "'view/common/header/before' => array(999 => 'startup/codecart_compatibility/normalizeThemeLinks')") !== false, 'Header event registered');
    requireSettingsTest(strpos($catalog, "'view/common/footer/before' => array(999 => 'startup/codecart_compatibility/normalizeThemeLinks')") !== false, 'Footer event registered');
    echo "UniShop2 settings startup checks passed.\n";
} finally {
    if (is_file($root . '/model/setting/uni_settings.php')) { unlink($root . '/model/setting/uni_settings.php'); }
    rmdir($root . '/model/setting');
    rmdir($root . '/model');
    rmdir($root);
}
