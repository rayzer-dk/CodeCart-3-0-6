<?php
namespace CodeCart\Core;

/**
 * Opt-in storefront shortcut. Admin session is read only; tokens never enter
 * storefront HTML. Actual editor access remains enforced by admin startup.
 */
final class StorefrontQuickEdit {
    private const MAP = [
        'product/product' => ['catalog/product', 'product_id', 'product_id'],
        'product/category' => ['catalog/category', 'category_id', 'path'],
        'information/information' => ['catalog/information', 'information_id', 'information_id'],
        'product/manufacturer/info' => ['catalog/manufacturer', 'manufacturer_id', 'manufacturer_id'],
        'blog/article' => ['blog/article', 'article_id', 'article_id'],
        'blog/category' => ['blog/category', 'blog_category_id', 'blog_category_id'],
        'product/manufacturer' => ['catalog/manufacturer', '', ''],
        'blog/blog' => ['blog/article', '', ''],
        'blog/home' => ['blog/article', '', ''],
    ];

    public function __construct(private \Registry $registry) {}

    private function enabled(): bool {
        return (int)$this->registry->get('config')->get('config_codecart_storefront_quick_edit') === 1
            && \codecart_is_https();
    }

    private function auth(): ?array {
        if (!$this->enabled()) { return null; }
        $request = $this->registry->get('request');
        $cookie = $request->cookie['OCADMINSESSID'] ?? '';
        if (!is_string($cookie) || !preg_match('/^[a-zA-Z0-9,-]{22,64}$/D', $cookie)) { return null; }

        // Do not open or write an admin session through the catalog Session class.
        $db = $this->registry->get('db');
        $row = $db->query("SELECT data FROM " . DB_PREFIX . "session WHERE session_id = '" . $db->escape($cookie)
            . "' AND expire > '" . $db->escape(gmdate('Y-m-d H:i:s')) . "' LIMIT 1");
        if (!$row->num_rows) { return null; }
        $session = json_decode($row->row['data'], true);
        if (!is_array($session)) { return null; }
        $uid = $session['user_id'] ?? '';
        $token = $session['user_token'] ?? '';
        if (!(is_int($uid) || (is_string($uid) && ctype_digit($uid))) || (int)$uid < 1
            || !is_string($token) || !preg_match('/^[a-zA-Z0-9]{32,128}$/D', $token)) { return null; }
        $uid = (int)$uid;
        $row = $db->query("SELECT u.user_group_id, g.permission FROM " . DB_PREFIX . "user u JOIN "
            . DB_PREFIX . "user_group g ON g.user_group_id = u.user_group_id WHERE u.user_id = " . $uid
            . " AND u.status = 1 LIMIT 1");
        if (!$row->num_rows) { return null; }
        $group = (int)$row->row['user_group_id'];
        $totp = new TotpManager($this->registry);
        if ($totp->isEnabled($uid)) {
            if ((int)($session['codecart_totp_verified_user_id'] ?? 0) !== $uid) { return null; }
        } elseif ($totp->isRequiredFor($group)) { return null; }
        $device = new DeviceAuthorization($this->registry);
        if ($device->enabled('admin') && !$device->isTrusted('admin', $uid)) { return null; }
        $permissions = json_decode($row->row['permission'], true);
        return ['token' => $token, 'permissions' => is_array($permissions) ? $permissions : []];
    }

    private static function origin(string $url): string {
        $p = parse_url($url);
        if (!is_array($p) || ($p['scheme'] ?? '') !== 'https' || empty($p['host'])
            || isset($p['user']) || isset($p['pass'])) { return ''; }
        return 'https://' . strtolower($p['host']) . (isset($p['port']) && $p['port'] !== 443 ? ':' . $p['port'] : '');
    }

    private function base(): string {
        $config = $this->registry->get('config');
        $base = rtrim((string)($config->get('config_ssl') ?: HTTPS_SERVER), '/');
        $p = parse_url($base);
        return self::origin($base) !== '' && !isset($p['query']) && !isset($p['fragment']) ? $base : '';
    }

    private function admin(): string {
        // Settings are saved in admin context, so renamed admin folders work
        // without directory scanning or executing a config file in the catalog.
        $url = (string)$this->registry->get('config')->get('config_codecart_storefront_quick_edit_admin');
        $p = parse_url($url);
        if (!is_array($p) || self::origin($url) === '' || self::origin($url) !== self::origin($this->base())
            || isset($p['query']) || isset($p['fragment'])
            || !preg_match('~^/(?:[A-Za-z0-9_.-]+/)+index\.php$~D', $p['path'] ?? '')
            || strpos($p['path'], '..') !== false) { return ''; }
        return $url;
    }

    public static function context(array $get): array {
        $kind = $get['route'] ?? 'common/home';
        if (!is_string($kind) || !isset(self::MAP[$kind])) { return ['common/home', 0]; }
        $key = self::MAP[$kind][2];
        $raw = $key !== '' ? ($get[$key] ?? '') : '';
        if (is_string($raw) && in_array($key, ['path', 'blog_category_id'], true)) {
            $parts = explode('_', $raw);
            $raw = end($parts);
        }
        $id = (is_string($raw) || is_int($raw)) && ctype_digit((string)$raw) ? (int)$raw : 0;
        return [$kind, $id];
    }

    public static function target(string $kind, int $id, array $permissions): array {
        $target = ['route' => 'common/dashboard'];
        if (!isset(self::MAP[$kind])) { return $target; }
        [$route, $key] = self::MAP[$kind];
        if (!in_array($route, (array)($permissions['access'] ?? []), true)) { return $target; }
        if ($key === '') { return ['route' => $route]; }
        if ($id > 0 && in_array($route, (array)($permissions['modify'] ?? []), true)) {
            return ['route' => $route . '/edit', $key => $id];
        }
        return $target;
    }

    private static function proof(string $token, string $kind, int $id): string {
        return hash_hmac('sha256', 'codecart-storefront-quick-edit|' . $kind . '|' . $id, $token);
    }

    public function append(string $output): string {
        if (strpos($output, 'quickedit-fixed') !== false) { return $output; }
        $auth = $this->auth();
        if ($auth === null || $this->admin() === '') { return $output; }
        $base = $this->base();
        if ($base === '') { return $output; }
        $config = $this->registry->get('config');
        [$kind, $id] = self::context($this->registry->get('request')->get);
        $target = self::target($kind, $id, $auth['permissions']);
        $edit = substr($target['route'], -5) === '/edit';
        $lang = strtolower(substr((string)$config->get('config_language'), 0, 2));
        $labels = [
            'uk' => ['Перейти до адмінки', 'Редагувати в адмінці'],
            'ru' => ['Перейти в админку', 'Редактировать в админке'],
            'en' => ['Open admin', 'Edit in admin'],
            'da' => ['Åbn administration', 'Rediger i administration'],
            'de' => ['Administration öffnen', 'Im Admin bearbeiten'],
        ];
        $title = ($labels[$lang] ?? $labels['en'])[$edit ? 1 : 0];
        $esc = static fn($s): string => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
        $prefix = strtolower(trim((string)$config->get('codecart_language_prefix_current')));
        if ($config->get('codecart_language_prefix_enabled') && preg_match('/^[a-z0-9][a-z0-9-]{0,31}$/D', $prefix)) {
            $base .= '/' . $prefix;
        }
        $html = <<<'HTML'
<style id="quickedit-fixed-style">
#quickedit-fixed{position:fixed!important;left:16px!important;bottom:calc(82px + env(safe-area-inset-bottom,0px))!important;z-index:9999!important;margin:0!important;padding:0!important;width:42px!important;height:42px!important;background:none!important;border:0!important;display:block!important}
#quickedit-fixed>button{position:relative!important;display:grid!important;place-items:center!important;box-sizing:border-box!important;width:100%!important;height:100%!important;margin:0!important;padding:0!important;border-radius:50%!important;border:0!important;background:#086AD5!important;color:#fff!important;box-shadow:0 3px 10px rgba(8,106,213,.28),0 1px 3px rgba(0,0,0,.12)!important;cursor:pointer!important;transition:transform .18s ease,box-shadow .18s ease!important}
#quickedit-fixed>button:hover{transform:translateY(-2px);box-shadow:0 5px 14px rgba(8,106,213,.36)!important}
#quickedit-fixed>button:active{transform:scale(.94)}
#quickedit-fixed>button:focus-visible{outline:2px solid #086AD5;outline-offset:3px}
#quickedit-fixed>button>i{position:absolute!important;inset:0!important;display:grid!important;place-items:center!important;width:100%!important;height:100%!important;margin:0!important;padding:0!important;opacity:0!important;font-size:19px!important;line-height:1!important;text-align:center!important;color:#fff!important;pointer-events:none!important}
#quickedit-fixed>button>i::before{display:block!important;position:static!important;margin:0!important;padding:0!important;line-height:1!important;transform:none!important}
#quickedit-fixed>button>svg{position:absolute!important;top:50%!important;left:50%!important;transform:translate(-50%,-50%)!important;width:20px!important;height:20px!important;margin:0!important;padding:0!important;display:block!important;color:#fff!important;pointer-events:none!important}
#quickedit-fixed.qe-fa>button>i{opacity:1!important}
#quickedit-fixed.qe-fa>button>svg{display:none!important}
@media(max-width:767px){#quickedit-fixed{left:12px!important;bottom:calc(164px + env(safe-area-inset-bottom,0px))!important;width:40px!important;height:40px!important}}
@media(prefers-reduced-motion:reduce){#quickedit-fixed>button{transition:none!important;transform:none!important}}
</style>
HTML;
        $html .= '<form id="quickedit-fixed" method="post" action="' . $esc($base . '/index.php?route=common/footer/codecartquickedit')
            . '" target="_blank" rel="noopener" autocomplete="off"><input type="hidden" name="kind" value="' . $esc($kind)
            . '"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="proof" value="'
            . self::proof($auth['token'], $kind, $id) . '"><button type="submit" title="' . $esc($title) . '" aria-label="' . $esc($title)
            . '"><i class="fa-solid fas fa-pen-to-square fa-edit" aria-hidden="true"></i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="15" height="16" rx="2"/><path d="m15 4 4 4-9 9-4 1 1-4z"/></svg></button></form>';
        $html .= <<<'JS'
<script data-euccp-category="necessary">(function(){try{var a=document.getElementById('quickedit-fixed'),i=a&&a.querySelector('i');if(!i||!document.fonts)return;document.fonts.ready.then(function(){var p=getComputedStyle(i,'::before'),c=p.content,f=p.fontFamily,w=p.fontWeight;if(!c||c==='none'||c==='normal'||c==='""'||c==="''"||!/awesome/i.test(f))return;document.fonts.load(w+' 19px '+f,c.slice(1,-1)).then(function(fonts){if(fonts.length)a.classList.add('qe-fa');}).catch(function(){});}).catch(function(){});}catch(e){}})();</script>
JS;
        $this->registry->get('response')->addHeader('Cache-Control: private, no-store, max-age=0');
        $pos = strripos($output, '</body>');
        return $pos === false ? $output . "\n" . $html : substr_replace($output, $html . "\n", $pos, 0);
    }

    public function destination(): ?string {
        if (!$this->enabled()) { return null; }
        $request = $this->registry->get('request');
        $server = $request->server;
        $origin = self::origin($this->base());
        $site = $server['HTTP_SEC_FETCH_SITE'] ?? '';
        $mode = $server['HTTP_SEC_FETCH_MODE'] ?? '';
        $sentOrigin = $server['HTTP_ORIGIN'] ?? '';
        // A no-referrer storefront policy can suppress Origin on a form POST.
        // Only accept that case with browser same-origin navigation metadata
        // and the session-bound proof verified below.
        $sameOrigin = $sentOrigin === $origin || (($sentOrigin === '' || $sentOrigin === 'null')
            && $site === 'same-origin' && $mode === 'navigate');
        if (($server['REQUEST_METHOD'] ?? '') !== 'POST' || $origin === '' || !$sameOrigin
            || ($site !== '' && $site !== 'same-origin') || ($mode !== '' && $mode !== 'navigate')) { return null; }
        $kind = $request->post['kind'] ?? '';
        $raw = $request->post['id'] ?? '';
        $proof = $request->post['proof'] ?? '';
        if (!is_string($kind) || ($kind !== 'common/home' && !isset(self::MAP[$kind]))
            || !(is_int($raw) || is_string($raw)) || !ctype_digit((string)$raw)
            || !is_string($proof) || !preg_match('/^[a-f0-9]{64}$/D', $proof)) { return null; }
        $id = (int)$raw;
        $auth = $this->auth();
        if ($auth === null || !hash_equals(self::proof($auth['token'], $kind, $id), $proof)) { return null; }
        $admin = $this->admin();
        if ($admin === '') { return null; }
        $target = self::target($kind, $id, $auth['permissions']);
        $target['user_token'] = $auth['token'];
        return $admin . '?' . http_build_query($target, '', '&', PHP_QUERY_RFC3986);
    }
}
