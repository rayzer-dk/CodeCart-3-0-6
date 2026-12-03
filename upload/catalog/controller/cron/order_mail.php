<?php
/** Expand a committed order event into queued deliveries, atomically and without SMTP. */
class ControllerCronOrderMail extends Controller {
    public function index($event = array()) {
        if (!is_array($event) || empty($event['history_id']) || empty($event['order_id']) || empty($event['new_order_status_id'])) {
            throw new \RuntimeException('Invalid queued order mail event.');
        }
        $this->load->model('checkout/order');
        $this->load->model('setting/setting');
        $order = $this->model_checkout_order->getOrder((int)$event['order_id']);
        if (!$order || (int)$order['store_id'] !== (int)$event['store_id']) { throw new \RuntimeException('Order mail source no longer exists.'); }
        $key = (int)$event['store_id'] . ':' . (int)$event['history_id'];
        $guard = new \CodeCart\Core\Idempotency($this->registry);
        $state = $guard->begin('mail.order.render', $key, hash('sha256', json_encode($event, JSON_THROW_ON_ERROR)), 604800, 900);
        if (!$state['acquired']) {
            if ($state['status'] === 'completed') { return true; }
            throw new \RuntimeException('Order mail rendering is already running.');
        }
        $originalConfig = $this->config;
        $originalLanguage = $this->language;
        $originalTransition = $this->registry->get('codecart_order_transition');
        $originalRender = $this->registry->get('codecart_order_mail_render');
        $transaction = false;
        try {
            $config = clone $originalConfig;
            $store = (int)$event['store_id'];
            $settings = $this->model_setting_setting->getSetting('config', 0);
            if ($store) { $settings = array_replace($settings, $this->model_setting_setting->getSetting('config', $store)); }
            foreach (array('config_email_logo','config_logo','config_tax','config_email','config_mail_engine','config_mail_parameter','config_mail_smtp_hostname','config_mail_smtp_username','config_mail_smtp_password','config_mail_smtp_port','config_mail_smtp_timeout','config_mail_alert','config_mail_alert_email','config_checkout_email_fallback','config_name','config_theme') as $name) {
                if (array_key_exists($name, $settings)) { $config->set($name, $settings[$name]); }
            }
            $theme = (string)$config->get('config_theme');
            if ($theme === '') { throw new \RuntimeException('Order mail store theme is missing.'); }
            $themeSettings = $this->model_setting_setting->getSetting('theme_' . $theme, 0);
            if ($store) { $themeSettings = array_replace($themeSettings, $this->model_setting_setting->getSetting('theme_' . $theme, $store)); }
            foreach ($themeSettings as $name => $value) { $config->set($name, $value); }
            if (!$config->get('theme_' . $theme . '_status')) { throw new \RuntimeException('Order mail store theme is disabled.'); }
            $config->set('config_store_id', $store);
            $config->set('config_language_id', (int)$order['language_id']);
            $config->set('config_language', $order['language_code']);
            $language = new \Language($order['language_code']);
            $language->load($order['language_code']);
            $this->registry->set('config', $config);
            $this->registry->set('language', $language);
            $this->registry->set('codecart_order_transition', $event);
            $this->registry->set('codecart_order_mail_render', true);
            $this->db->beginTransaction();
            $transaction = true;
            if ($this->load->controller('mail/order/queued', $event, true) !== true) { throw new \RuntimeException('Order mail rendering failed.'); }
            if (!$guard->complete('mail.order.render', $key, true, $state['owner_token'])) { throw new \RuntimeException('Order mail rendering ownership changed.'); }
            $this->db->commit();
            $transaction = false;
            return true;
        } catch (\Throwable $e) {
            if ($transaction) { $this->db->rollback(); }
            try { $guard->fail('mail.order.render', $key, null, $state['owner_token']); } catch (\Throwable $ignored) {}
            throw $e;
        } finally {
            $this->registry->set('config', $originalConfig);
            $this->registry->set('language', $originalLanguage);
            $this->registry->set('codecart_order_transition', $originalTransition);
            $this->registry->set('codecart_order_mail_render', $originalRender);
        }
    }
}
