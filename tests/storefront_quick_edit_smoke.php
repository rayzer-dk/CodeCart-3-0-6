<?php
// Self-contained smoke test: no database, no network, no real admin session.
namespace CodeCart\Core {
    final class TotpManager {
        public function __construct($registry) { $this->registry = $registry; }
        private $registry;
        public function isEnabled(int $id): bool { return (bool)$this->registry->get('config')->get('mfa_enabled'); }
        public function isRequiredFor(int $id): bool { return (bool)$this->registry->get('config')->get('mfa_required'); }
    }
    final class DeviceAuthorization {
        public function __construct($registry) { $this->registry = $registry; }
        private $registry;
        public function enabled(string $type): bool { return (bool)$this->registry->get('config')->get('device_enabled'); }
        public function isTrusted(string $type, int $id): bool { return (bool)$this->registry->get('config')->get('device_trusted'); }
    }
}
namespace {
    define('DB_PREFIX', 'oc_');
    define('HTTPS_SERVER', 'https://shop.example/');
    function codecart_is_https(): bool { return true; }
    final class Registry {
        public function __construct(private array $values) {}
        public function get(string $key) { return $this->values[$key]; }
    }
    final class TestConfig {
        public array $data = [];
        public function get($key) { return $this->data[$key] ?? null; }
    }
    final class TestDb {
        public int $calls = 0;
        public array $session = [];
        public bool $active = true;
        public function escape($v) { return addslashes($v); }
        public function query($sql) {
            $this->calls++;
            if (strpos($sql, 'oc_session') !== false) {
                return (object)['num_rows' => (int)(bool)$this->session, 'row' => ['data' => json_encode($this->session)]];
            }
            return (object)['num_rows' => (int)$this->active, 'row' => ['user_group_id' => 1,
                'permission' => json_encode(['access' => ['catalog/product', 'catalog/category', 'blog/article'], 'modify' => ['catalog/product', 'catalog/category', 'blog/article']])]];
        }
    }
    final class TestResponse {
        public array $headers = [];
        public function addHeader($header) { $this->headers[] = $header; }
    }
    require __DIR__ . '/../upload/system/library/codecart/src/StorefrontQuickEdit.php';
    $c = new TestConfig();
    $db = new TestDb();
    $resp = new TestResponse();
    $req = (object)['cookie' => [], 'get' => ['route' => 'product/product', 'product_id' => '84'], 'post' => [], 'server' => []];
    $service = new \CodeCart\Core\StorefrontQuickEdit(new Registry(['config' => $c, 'db' => $db, 'response' => $resp, 'request' => $req]));
    $checks = 0;
    $check = static function($ok, $label) use (&$checks) { if (!$ok) { throw new \RuntimeException($label); } $checks++; };
    $page = '<html><body></body></html>';
    $check($service->append($page) === $page && $db->calls === 0, 'disabled');
    $c->data = ['config_codecart_storefront_quick_edit' => 1, 'config_codecart_storefront_quick_edit_admin' => 'https://shop.example/renamed-admin/index.php'];
    $check($service->append($page) === $page && $db->calls === 0, 'guest zero SQL');
    $req->cookie['OCADMINSESSID'] = ['bad'];
    $check($service->append($page) === $page && $db->calls === 0, 'malformed cookie');
    $req->cookie['OCADMINSESSID'] = str_repeat('a',32);
    $check($service->append($page) === $page, 'expired session');
    $token = str_repeat('x',32);
    $db->session = ['user_id' => 1, 'user_token' => $token];
    $db->active = false;
    $check($service->append($page) === $page, 'disabled admin');
    $db->active = true;
    $c->data['mfa_enabled'] = true;
    $check($service->append($page) === $page, 'MFA pending');
    $db->session['codecart_totp_verified_user_id'] = 1;
    $c->data['device_enabled'] = true;
    $check($service->append($page) === $page, 'untrusted device');
    $c->data['device_trusted'] = true;
    $html = $service->append($page);
    $check(strpos($html, 'id="quickedit-fixed"') !== false, 'admin button');
    $check(strpos($html, $token) === false, 'no token in HTML');
    $check(strpos($html, '#086AD5') !== false && strpos($html, 'fa-pen-to-square') !== false && strpos($html, '<svg') !== false, 'button design');
    $check($service->append($html) === $html, 'no duplicate');
    $check(in_array('Cache-Control: private, no-store, max-age=0', $resp->headers, true), 'private caching');
    preg_match('/name="proof" value="([a-f0-9]{64})"/', $html, $m);
    $req->post = ['kind' => 'product/product', 'id' => '84', 'proof' => $m[1]];
    $req->server = ['REQUEST_METHOD' => 'GET', 'HTTP_ORIGIN' => 'https://shop.example'];
    $check($service->destination() === null, 'GET refused');
    $req->server['REQUEST_METHOD'] = 'POST';
    $req->server['HTTP_ORIGIN'] = 'https://other.example';
    $check($service->destination() === null, 'cross-origin refused');
    $req->server['HTTP_ORIGIN'] = 'https://shop.example';
    $check($service->destination() === 'https://shop.example/renamed-admin/index.php?route=catalog%2Fproduct%2Fedit&product_id=84&user_token=' . $token, 'valid redirect');
    $req->server['HTTP_ORIGIN'] = 'null';
    $check($service->destination() === null, 'opaque origin without navigation metadata refused');
    $req->server['HTTP_SEC_FETCH_SITE'] = 'same-origin';
    $req->server['HTTP_SEC_FETCH_MODE'] = 'navigate';
    $check($service->destination() !== null, 'same-origin navigation with no-referrer policy');
    $req->server['HTTP_SEC_FETCH_SITE'] = 'cross-site';
    $check($service->destination() === null, 'cross-site navigation refused');
    $req->server['HTTP_SEC_FETCH_SITE'] = 'same-origin';
    $req->post['id'] = '85';
    $check($service->destination() === null, 'proof binds ID');
    $req->post['id'] = '84';
    $c->data['config_codecart_storefront_quick_edit_admin'] = 'https://other.example/admin/index.php';
    $check($service->destination() === null, 'cross-origin admin URL refused');
    $c->data['config_codecart_storefront_quick_edit_admin'] = 'https://shop.example/renamed-admin/index.php';
    $db->session = [];
    $check($service->destination() === null, 'logout invalidates proof');
    $check(\CodeCart\Core\StorefrontQuickEdit::context(['route'=>'product/category','path'=>'4_17']) === ['product/category',17], 'nested category');
    $check(\CodeCart\Core\StorefrontQuickEdit::context(['route'=>'blog/category','blog_category_id'=>'3_8']) === ['blog/category',8], 'nested blog category');
    $check(\CodeCart\Core\StorefrontQuickEdit::target('product/product',84,['access'=>['catalog/product']]) === ['route'=>'common/dashboard'], 'modify permission');
    $check(\CodeCart\Core\StorefrontQuickEdit::target('blog/article',5,['access'=>['blog/article'],'modify'=>['blog/article']]) === ['route'=>'blog/article/edit','article_id'=>5], 'blog editor');
    $check(\CodeCart\Core\StorefrontQuickEdit::context(['route'=>['bad']]) === ['common/home',0], 'malformed route');
    echo "Storefront quick edit: $checks checks passed\n";
}
