<?php
class ControllerExtensionAnalyticsGoogle extends Controller {
    public function index() {
        if (!$this->config->get('analytics_google_status')) { return ''; }
        if ($this->config->get('analytics_google_mode') === 'native') {
            try {
                if (!class_exists(\CodeCart\Core\Ga4Ecommerce::class) || !is_file(DIR_APPLICATION . 'view/javascript/codecart/analytics/ga4-ecommerce.js')) { return ''; }
                $id = \CodeCart\Core\Ga4Ecommerce::measurementId($this->config);
            } catch (\Throwable $e) {
                $this->log->write('GA4 initialization unavailable.');
                return '';
            }
            if ($id === '') { return ''; }
            $events = $this->registry->get('codecart_ga4_page_events') ?: [];
            $route = (string)($this->request->get['route'] ?? '');
            if (($this->customer->isLogged() || !$this->config->get('config_customer_price')) && (strpos($route, 'checkout/') === 0 || strpos($route, 'extension/') === 0)) {
                try {
                    $checkout = \CodeCart\Core\CheckoutRouteResolver::resolve($this->config, DIR_APPLICATION, defined('DIR_STORAGE') ? DIR_STORAGE : '');
                    $type = $route === 'checkout/cart' ? 'view_cart' : ($route === $checkout ? 'begin_checkout' : '');
                    if ($type !== '') {
                        $event = \CodeCart\Core\Ga4Ecommerce::cartEvent($this->registry, $type, $this->cart->getProducts());
                        if ($event) { $events[] = $event; }
                    }
                } catch (\Throwable $e) {
                    $this->log->write('GA4 checkout event unavailable.');
                }
            }
            $payload = json_encode(['id'=>$id, 'store'=>(int)$this->config->get('config_store_id'), 'events'=>$events], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
            return '<script defer src="catalog/view/javascript/codecart/analytics/ga4-ecommerce.js?v=1" data-cc-ga4="' . htmlspecialchars((string)$payload, ENT_QUOTES, 'UTF-8') . '"></script>';
        }
        $consent = new \CodeCart\Core\CookieConsent($this->registry);
        if ($consent->enabled() && !$consent->allowed('analytics')) { return ''; }
        return html_entity_decode($this->config->get('analytics_google_code'), ENT_QUOTES, 'UTF-8');
    }
}
