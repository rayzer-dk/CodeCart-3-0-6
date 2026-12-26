<?php
declare(strict_types=1);

$root = dirname(__DIR__);
require $root . '/upload/system/engine/registry.php';
require $root . '/upload/system/engine/model.php';
require $root . '/upload/system/engine/controller.php';
require $root . '/upload/system/library/config.php';
require $root . '/upload/admin/model/setting/extension.php';
require $root . '/upload/admin/controller/extension/extension/feed.php';

$base = sys_get_temp_dir() . '/cc-extension-status-' . bin2hex(random_bytes(6)) . '/';
define('DIR_APPLICATION', $base);
$dir = $base . 'controller/extension/feed/';
mkdir($dir, 0700, true);
foreach (['codecart_sitemap_pro', 'google_sitemap', 'merchant_feed_simple_xml_pro', 'nix_cron'] as $name) {
    file_put_contents($dir . $name . '.php', '<?php');
}

class StatusFixtureModel extends ModelSettingExtension {
    public function getInstalled($type) { return ['codecart_sitemap_pro', 'google_sitemap', 'merchant_feed_simple_xml_pro']; }
    public function getInstallDates($type) { return []; }
}
class StatusFixtureLanguage {
    public function get($key) {
        return in_array($key, ['extension', 'codecart_sort'], true) ? $this : $key;
    }
}
class StatusFixtureLoader {
    public function model($route) {}
    public function language($route, $alias = '') {}
    public function controller($route) { return ''; }
    public function view($route, $data) { return $data; }
}
class StatusFixtureResponse {
    public $data;
    public function setOutput($data) { $this->data = $data; }
}
class StatusFixtureUrl {
    public function link($route, $args = '', $secure = false) { return $route; }
}
class StatusFixtureSettings {
    public $values = [];
    public $reads = 0;
    public function getSettingValue($key, $store_id = 0) {
        $this->reads++;
        return $this->values[$store_id][$key] ?? null;
    }
}
function check(bool $valid, string $message): void {
    if (!$valid) { throw new RuntimeException($message); }
    echo "PASS $message\n";
}

try {
    $registry = new Registry();
    $config = new Config();
    $registry->set('config', $config);
    $registry->set('language', new StatusFixtureLanguage());
    $registry->set('load', new StatusFixtureLoader());
    $registry->set('url', new StatusFixtureUrl());
    $registry->set('session', (object)['data' => ['user_token' => 'fixture']]);
    $response = new StatusFixtureResponse();
    $registry->set('response', $response);
    $settings = new StatusFixtureSettings();
    $registry->set('model_setting_setting', $settings);
    $model = new StatusFixtureModel($registry);
    $registry->set('model_setting_extension', $model);
    $controller = new ControllerExtensionExtensionFeed($registry);
    $sitemap = 'module_codecart_sitemap_pro_status';
    $canonical = 'feed_codecart_sitemap_pro_status';
    $config->set($sitemap, '1');
    $config->set('feed_google_sitemap_status', '0');
    $config->set('feed_merchant_feed_simple_xml_pro_status', '1');
    $read = static function () use ($controller, $response): array {
        $controller->index();
        return array_column($response->data['extensions'], null, 'code');
    };
    $rows = $read();
    check($rows['nix_cron']['name'] === 'nix_cron' && !$rows['nix_cron']['installed'], 'Unknown translation shows extension code without installing it');
    check($rows['codecart_sitemap_pro']['status_enabled'] === true && $rows['codecart_sitemap_pro']['status'] === 'text_enabled', 'Sitemap PRO enabled in actual feed list');
    check($rows['google_sitemap']['status_enabled'] === false, 'Native sitemap remains disabled');
    check($rows['merchant_feed_simple_xml_pro']['status_enabled'] === true, 'Other enabled feed remains enabled');
    check($rows['codecart_sitemap_pro']['installed'] === true && $rows['codecart_sitemap_pro']['date_installed'] === '', 'Registration and unknown historical date preserved');
    $config->set($sitemap, '0');
    $config->set($canonical, '1');
    check($read()['codecart_sitemap_pro']['status_enabled'] === false, 'Stale feed key cannot override actual disabled Sitemap PRO');
    $config->set($sitemap, '1');
    $config->set($canonical, '0');
    check($read()['codecart_sitemap_pro']['status_enabled'] === true, 'Stale feed key cannot conceal actual enabled Sitemap PRO');
    $config->set($sitemap, null);
    check($read()['codecart_sitemap_pro']['status_enabled'] === false, 'Missing real Sitemap PRO status remains disabled');
    check($model->getDisplayStatus('feed', 'codecart_sitemap_pro') === null, 'Missing status distinct from explicit zero');
    $config->set('module_unrelated_status', '1');
    check($model->getDisplayStatus('feed', 'unrelated') === null, 'Unrelated module namespace not used');
    $config->set('payment_example_status', '0');
    check($model->getDisplayStatus('payment', 'example') === false, 'Standard payment explicit zero preserved');
    $config->set('payment_example_status', '1');
    check($model->getDisplayStatus('payment', 'example') === true, 'Standard payment enabled preserved');
    $legacy = [
        ['module', 'abandoned_cart_pro', 'abandoned_cart_pro_status'],
        ['module', 'autoseotitle', 'autoseotitle_enable'],
        ['module', 'extension_cleanup_pro', 'extension_cleanup_pro_status'],
        ['module', 'product_currency_input_pro', 'product_currency_input_pro_status'],
        ['module', 'smsfly', 'sfconfig_status'],
        ['payment', 'payment_pro_hub', 'payment_pro_hub_status'],
    ];
    foreach ($legacy as [$type, $code, $key]) {
        $standard = $type . '_' . $code . '_status';
        $config->set($standard, '0');
        $config->set($key, '1');
        check($model->getDisplayStatus($type, $code) === true, $code . ': enabled from real setting');
        check($config->get($standard) === '0', $code . ': native runtime key unchanged');
        $config->set($standard, '1');
        $config->set($key, '0');
        check($model->getDisplayStatus($type, $code) === false, $code . ': stale native key cannot override disabled setting');
        $config->set($key, null);
        check($model->getDisplayStatus($type, $code) === null, $code . ': absent authoritative setting distinct from OFF');
    }
    $config->set('module_codecart_sitemap_pro_status', '1');
    check($model->getDisplayStatus('module', 'codecart_sitemap_pro') === true, 'Ordinary module route is independent from feed mapping');
    $config->set('payment_stripe_status', '0');
    $config->set('payment_pro_hub_status', '1');
    check($model->getDisplayStatus('payment', 'stripe') === false, 'Payment hub does not enable individual payment adapters');
    $config->set('shipping_smsfly_status', '0');
    $config->set('sfconfig_status', '1');
    check($model->getDisplayStatus('shipping', 'smsfly') === false, 'SMSfly alias limited to module namespace');
    check($settings->reads === 0, 'Primary store status resolved without database queries');
    $settings->values[2] = ['theme_example_status' => '0'];
    $settings->values[3] = ['theme_example_status' => '1'];
    $config->set('theme_example_status', '1');
    check($model->getDisplayStatus('theme', 'example', 2) === false, 'Secondary store disabled independent of primary');
    check($model->getDisplayStatus('theme', 'example', 3) === true, 'Secondary store enabled independently');
    check($model->getDisplayStatus('theme', 'example', 4) === null, 'Secondary store missing status does not inherit');
} finally {
    foreach (glob($dir . '*.php') ?: [] as $file) { unlink($file); }
    foreach ([$dir, dirname(rtrim($dir, '/')), $base . 'controller', $base] as $path) { rmdir($path); }
}
