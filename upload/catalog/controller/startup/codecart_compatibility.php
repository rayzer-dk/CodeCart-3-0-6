<?php
class ControllerStartupCodecartCompatibility extends Controller {
    public function index() {
        \CodeCart\Core\Unishop2Compatibility::initializeSettings($this->registry);
    }

    public function normalizeThemeLinks(&$route = null, &$data = null, &$code = null) {
        if (!is_string($route) || !is_array($data) || $this->config->get('config_theme') !== 'unishop2') {
            return;
        }
        $base = codecart_is_https((array)$this->request->server)
            ? (string)$this->config->get('config_ssl')
            : (string)$this->config->get('config_url');
        if ($route === 'common/header' && isset($data['base']) && is_string($data['base'])) {
            $base = $data['base'];
        }
        $data = (new \CodeCart\Core\Unishop2Compatibility($this->registry))->normalizeNavigationLinks($route, $data, $base);
    }
}
