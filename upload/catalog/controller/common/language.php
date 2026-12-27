<?php
// * @source See SOURCE.txt for source and other copyright.
// * @license GNU General Public License version 3; see LICENSE.txt

class ControllerCommonLanguage extends Controller {
    public function index() {
        $this->load->language('common/language');

        $secure = codecart_is_https();
        $data['action'] = $this->url->link('common/language/language', '', $secure);
        $data['code'] = isset($this->session->data['language']) ? (string)$this->session->data['language'] : (string)$this->config->get('config_language');

        $this->load->model('localisation/language');
        $results = $this->model_localisation_language->getLanguages();
        $data['languages'] = array();

        foreach ($results as $result) {
            if (!empty($result['status'])) {
                $data['languages'][] = array('name' => $result['name'], 'code' => $result['code'], 'href' => '', 'image' => $result['image'] ?? '');
                if ((int)$result['language_id'] === (int)$this->config->get('config_language_id')) {
                    $data['code'] = $result['code'];
                }
            }
        }

        if (!isset($this->request->get['route'])) {
            $route = 'common/home';
            $url = '';
        } else {
            $url_data = $this->request->get;
            unset($url_data['_route_']);
            if ($this->config->get('codecart_language_prefix_enabled')) {
                unset($url_data['language']);
            }
            $route = isset($url_data['route']) ? (string)$url_data['route'] : 'common/home';
            unset($url_data['route']);
            array_walk_recursive($url_data, function (&$value) {
                $value = html_entity_decode((string)$value, ENT_QUOTES, 'UTF-8');
            });
            $url =$url_data ? '&' . http_build_query($url_data, '', '&') : '';
        }

        if ($this->config->get('config_seo_url') || $this->config->get('codecart_language_prefix_enabled')) {
            $data['redirect'] = base64_encode(json_encode(array('route' => $route, 'url' => $url, 'protocol' => $secure)));
        } else {
            $data['redirect'] = $this->url->link($route, $url, $secure);
        }

        // In native prefix mode render real crawlable language links. This avoids
        // a POST -> redirect chain and lets /en/... itself select the language.
        // Legacy/no-prefix stores keep the standard POST selector as fallback.
        if ($this->config->get('codecart_language_prefix_enabled')) {
            $saved_language_id = (int)$this->config->get('config_language_id');
            $saved_prefix = (string)$this->config->get('codecart_language_prefix_current');

            foreach ($data['languages'] as &$language) {
                $language_code = (string)$language['code'];
                if (!isset($results[$language_code]) || empty($results[$language_code]['status'])) {
                    continue;
                }

                $this->config->set('config_language_id', (int)$results[$language_code]['language_id']);
                $this->config->set('codecart_language_prefix_current', isset($results[$language_code]['url_prefix']) ? strtolower(trim((string)$results[$language_code]['url_prefix'])) : '');

                if ($route === 'common/home') {
                    $base = $this->getCatalogBaseUrl($secure);
                    $prefix = (string)$this->config->get('codecart_language_prefix_current');
                    $language['href'] = $base . ($prefix !== '' ? rawurlencode($prefix) . '/' : '');
                } else {
                    $language['href'] = $this->selectedLanguageLink($route, $url, $secure, $language_code, $results);
                }
            }
            unset($language);

            $this->config->set('config_language_id', $saved_language_id);
            $this->config->set('codecart_language_prefix_current', $saved_prefix);
        }

        return $this->load->view('common/language', $data);
    }

    public function language() {
        $this->load->model('localisation/language');

        if ($this->config->get('config_seo_url') || $this->config->get('codecart_language_prefix_enabled')) {
            $this->seoLanguage();
            return;
        }

        if (isset($this->request->post['code'])) {
            $this->session->data['language'] = (string)$this->request->post['code'];
            // This cookie is set only after the visitor actively selects a
            // language. Automatic OpenCart language initialization does not set it.
            $selectedErrorLanguage = strtolower(trim((string)$this->request->post['code']));
            if (in_array($selectedErrorLanguage, array('uk-ua', 'ru-ru', 'en-gb'), true)) {
                $this->session->data['codecart_error_language_explicit'] = $selectedErrorLanguage;
                setcookie('codecart_error_language', $selectedErrorLanguage, time() + 2592000, '/', '', codecart_is_https(), true);
            }
        }

        if (isset($this->request->post['redirect']) && codecart_is_safe_redirect($this->request->post['redirect'], array($this->config->get('config_url'), $this->config->get('config_ssl')))) {
            $this->response->redirect($this->request->post['redirect']);
        } else {
            $this->response->redirect($this->url->link('common/home'));
        }
    }

    private function seoLanguage() {
        $secure = codecart_is_https();
        $languages = $this->model_localisation_language->getLanguages();
        $selected = isset($this->request->post['code']) ? trim((string)$this->request->post['code']) : '';
        $explicitSelection = $selected !== '' && isset($languages[$selected]) && !empty($languages[$selected]['status']);

        if ($selected === '' || !isset($languages[$selected]) || empty($languages[$selected]['status'])) {
            $selected = isset($this->session->data['language']) && isset($languages[$this->session->data['language']]) ? (string)$this->session->data['language'] : (string)$this->config->get('config_language');
        }

        if (isset($languages[$selected])) {
            $this->session->data['language'] = $selected;
            if ($explicitSelection && in_array($selected, array('uk-ua', 'ru-ru', 'en-gb'), true)) {
                $this->session->data['codecart_error_language_explicit'] = $selected;
                setcookie('codecart_error_language', $selected, time() + 2592000, '/', '', $secure, true);
            }
            $this->config->set('config_language_id', (int)$languages[$selected]['language_id']);
            $prefix = isset($languages[$selected]['url_prefix']) ? strtolower(trim((string)$languages[$selected]['url_prefix'])) : '';
            $this->config->set('codecart_language_prefix_current', $prefix);
            $this->config->set('codecart_language_prefix_explicit', $this->config->get('codecart_language_prefix_enabled') ? 1 : 0);
            setcookie('language', $selected, time() + 2592000, '/', '', $secure, true);
        }

        $route = 'common/home';
        $url = '';
        if (isset($this->request->post['redirect'])) {
            $decoded = base64_decode((string)$this->request->post['redirect'], true);
            $redirect_data = $decoded !== false ? json_decode($decoded, true) : null;
            if (is_array($redirect_data) && isset($redirect_data['route']) && is_string($redirect_data['route']) && preg_match('/^[a-zA-Z0-9_\\/.-]+$/', $redirect_data['route'])) {
                $route = $redirect_data['route'];
                $url = isset($redirect_data['url']) && is_string($redirect_data['url']) ? $redirect_data['url'] : '';
            }
        }

        // Home is special: there is no SEO keyword to rewrite. Build the selected
        // language root directly so stale common/home seo_url rows cannot win.
        if ($route === 'common/home' && isset($languages[$selected])) {
            $base = $this->getCatalogBaseUrl($secure);
            $prefix = isset($languages[$selected]['url_prefix']) ? strtolower(trim((string)$languages[$selected]['url_prefix'])) : '';
            $this->response->redirect($base . ($prefix !== '' ? rawurlencode($prefix) . '/' : ''));
            return;
        }

        $this->response->redirect($this->selectedLanguageLink($route, $url, $secure, $selected, $languages));
    }

    // Normalize the final URL, after all native and extension rewrite hooks.
    // A legacy SEO/OCMOD hook can retain the old folder while rewriting the
    // keyword in the newly selected language.
    private function selectedLanguageLink($route, $args, $secure, $selected, array $languages) {
        $url = $this->url->link($route, $args, $secure);
        if (!$this->config->get('codecart_language_prefix_enabled') || !isset($languages[$selected])
            || empty($languages[$selected]['status'])
            || preg_match('#^(?:api/|cron/|extension/feed/|extension/payment/|common/language/language$)#i', $route)) {
            return $url;
        }

        $prefixes = array();
        foreach ($languages as $info) {
            $prefix = strtolower(trim((string)($info['url_prefix'] ?? '')));
            if (!empty($info['status']) && preg_match('/^[a-z0-9][a-z0-9-]{0,31}$/', $prefix)) {
                $prefixes[$prefix] = true;
            }
        }
        $target = strtolower(trim((string)($languages[$selected]['url_prefix'] ?? '')));
        if ($target !== '' && !isset($prefixes[$target])) {
            return $url;
        }

        // Work relative to the configured store root, including subdirectories.
        // Never rewrite the host, query string, or fragment.
        $bases = array_unique(array_filter(array(
            $this->getCatalogBaseUrl($secure),
            (string)$this->config->get('config_ssl'),
            (string)$this->config->get('config_url')
        )));
        usort($bases, static function ($a, $b) { return strlen($b) <=> strlen($a); });
        foreach ($bases as $base) {
            $base = rtrim($base, '/') . '/';
            if (strpos($url, $base) !== 0) {
                continue;
            }
            $relative = substr($url, strlen($base));
            $length = strcspn($relative, '?#');
            $path = substr($relative, 0, $length);
            $suffix = substr($relative, $length);
            $parts = explode('/', $path, 2);
            // A leading configured language folder is reserved routing metadata.
            // Remove only that folder, not any segment inside the SEO alias.
            if (isset($prefixes[strtolower(rawurldecode($parts[0]))])) {
                $path = $parts[1] ?? '';
            }
            return $base . ($target !== '' ? rawurlencode($target) . '/' : '') . $path . $suffix;
        }
        return $url;
    }

    private function getCatalogBaseUrl($secure) {
        $candidates = array(
            (string)($secure ? $this->config->get('config_ssl') : $this->config->get('config_url')),
            (string)$this->config->get('config_ssl'),
            (string)$this->config->get('config_url')
        );
        foreach ($candidates as $candidate) {
            $candidate = trim($candidate);
            $parts = $candidate !== '' ? parse_url($candidate) : false;
            if (is_array($parts) && !empty($parts['host'])) {
                return rtrim($candidate, '/') . '/';
            }
        }

        $host = isset($this->request->server['HTTP_HOST']) ? preg_replace('/[^A-Za-z0-9.:-]/', '', (string)$this->request->server['HTTP_HOST']) : '';
        if ($host === '') {
            return '/';
        }
        $script = isset($this->request->server['SCRIPT_NAME']) ? str_replace('\\', '/', (string)$this->request->server['SCRIPT_NAME']) : '/index.php';
        $dir = rtrim(str_replace('\\', '/', dirname($script)), '/.');
        return ($secure ? 'https://' : 'http://') . $host . ($dir !== '' ? $dir . '/' : '/');
    }
}
