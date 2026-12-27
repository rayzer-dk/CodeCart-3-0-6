<?php
class ControllerStartupCodeCartAiReady extends Controller {
    public function index(): void {
        if (!$this->config->get('codecart_webmcp_status') || (int)$this->config->get('config_store_id') !== 0) {
            return;
        }

        $route = $this->request->get['route'] ?? 'common/home';
        if (($this->request->server['REQUEST_METHOD'] ?? '') !== 'GET' || !in_array($route, array(
            'common/home', 'product/category', 'product/product', 'product/search',
            'product/manufacturer', 'product/manufacturer/info', 'product/special'
        ), true)) {
            return;
        }

        $secure = codecart_is_https((array)$this->request->server);
        $token = (string)$this->config->get('codecart_webmcp_origin_trial');
        if ($secure && preg_match('~\A[A-Za-z0-9+/_-]{1,2046}={0,2}\z~', $token)) {
            $this->response->addHeader('Origin-Trial: ' . $token);
        }

        // The form adapter and trial token are independent of catalog tool ownership.
        $forms = 'catalog/view/javascript/codecart/webmcp-forms.js?v=' . CODECART_PACKAGE_BUILD . '-forms3';
        $locale = strtolower(explode('-', (string)($this->session->data['language'] ?? $this->config->get('config_language')))[0]);
        // The application language directory is resolved at runtime. An incomplete
        // update must not break public storefront pages: the adapter has English defaults.
        $translationPath = realpath(DIR_LANGUAGE . 'codecart_webmcp_forms.php');
        if ($translationPath !== false && is_file($translationPath)) {
            $translations = require $translationPath;
            $labels = is_array($translations) ? ($translations[$locale] ?? $translations['en'] ?? null) : null;
            if (is_array($labels)) {
                $forms .= '&labels=' . rawurlencode(base64_encode(json_encode($labels, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)));
            }
        }
        $search = str_replace('&amp;', '&', $this->url->link('product/search', '', $secure));
        $forms .= '&uniSearch=' . rawurlencode($search);
        if ($route === 'product/category' && isset($this->request->get['path']) && is_string($this->request->get['path'])
            && preg_match('/^[1-9][0-9]*(?:_[1-9][0-9]*)*$/D', $this->request->get['path'])) {
            $args = 'path=' . rawurlencode($this->request->get['path']);
            foreach (array('sort', 'order', 'limit') as $key) {
                if (isset($this->request->get[$key]) && is_scalar($this->request->get[$key])) {
                    $args .= '&' . $key . '=' . rawurlencode((string)$this->request->get[$key]);
                }
            }
            $filter = str_replace('&amp;', '&', $this->url->link('product/category', $args, $secure));
            $forms .= '&uniFilter=' . rawurlencode($filter);
        }
        $this->document->addScript(
            $forms,
            'footer'
        );
        if ($this->config->get('module_codecart_ai_ready_pro_status') && $this->config->get('module_codecart_ai_ready_pro_webmcp_frontend_status')) {
            return;
        }

        $endpoint = str_replace('&amp;', '&', $this->url->link('extension/module/codecart_ai_ready', '', $secure));
        $this->document->addScript(
            'catalog/view/javascript/codecart/webmcp.js?endpoint=' . rawurlencode($endpoint) . '&v=' . CODECART_PACKAGE_BUILD . '-toolmanager',
            'footer'
        );
    }
}
