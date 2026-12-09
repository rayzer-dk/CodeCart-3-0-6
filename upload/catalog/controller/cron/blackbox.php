<?php
class ControllerCronBlackbox extends Controller {
    public function index($args = array()) {
        $secret = (string)$this->config->get('codecart_scheduler_key');
        $signature = is_array($args) ? ($args['_codecart_blackbox_dispatch'] ?? '') : '';
        if (strlen($secret) < 32 || !is_string($signature) || !hash_equals(hash_hmac('sha256', 'cron/blackbox', $secret), $signature)) {
            throw new \RuntimeException('BlackBox can only be invoked by the protected scheduler.');
        }
        require_once DIR_SYSTEM . 'library/codecart/blackbox_store.php';
        try {
            return (new \CodeCart\Integration\BlackBoxStore($this->registry))->runAutomatic();
        } catch (\Throwable $e) {
            // Do not expose customer data or request URLs in scheduler logs.
            return ['status' => 'error', 'processed' => 0, 'failed' => 1, 'message' => 'BlackBox screening worker failed.'];
        }
    }
}
