<?php
class ControllerExtensionAnalyticsCodeCartVitals extends Controller {
    private function consent(): bool {
        $consent=new \CodeCart\Core\CookieConsent($this->registry);
        // No RUM if the native consent banner is disabled or no affirmative decision exists.
        return $consent->enabled() && $consent->hasDecision() && $consent->allowed('analytics');
    }

    private function storage(): \CodeCart\Core\WebVitals {
        return new \CodeCart\Core\WebVitals(DIR_STORAGE.'codecart_vitals/',(int)$this->config->get('config_store_id'));
    }

    public function index(): string {
        try {
            if (($this->request->server['REQUEST_METHOD']??'')!=='GET' || $this->response->getStatusCode()!==200 ||
                strtolower((string)($this->request->server['HTTP_X_REQUESTED_WITH']??''))==='xmlhttprequest') { return ''; }
            $vitals=\CodeCart\Core\WebVitals::class;
            $crawler=$vitals::declaredCrawler((array)$this->request->server);
            if ($crawler) {
                if ($vitals::enabled($this->config,'crawl') && random_int(1,100)<=$vitals::SAMPLE_RATE) {
                    $flags=$vitals::crawlFlags((array)$this->request->get,new \CodeCart\Core\SeoPolicy($this->registry));
                    if ($flags) { $this->storage()->recordCrawl($flags); }
                }
                return '';
            }
            if (!$vitals::enabled($this->config,'rum') || !$this->consent()) { return ''; }
            $scope=$vitals::pageScope((array)$this->request->get);
            if ($scope==='' || random_int(1,100)>$vitals::SAMPLE_RATE) { return ''; }
            // Only fixed, public route labels are emitted, never the current URL or an identifier.
            return '<script src="catalog/view/javascript/codecart/web-vitals/v5.1.0/web-vitals.iife.js" defer></script>'
                .'<script src="catalog/view/javascript/codecart/web-vitals/collector.js?v=2" data-cc-vitals-scope="'.htmlspecialchars($scope,ENT_QUOTES,'UTF-8').'" defer></script>';
        } catch (\Throwable $ignored) { return ''; } // Analytics must not affect customer pages.
    }

    public function collect(): void {
        $this->response->addHeader('Cache-Control: no-store');
        $this->response->addHeader('Content-Type: application/json; charset=utf-8');
        try {
            $vitals=\CodeCart\Core\WebVitals::class;
            $base=(string)$this->config->get(codecart_is_https((array)$this->request->server)?'config_ssl':'config_url');
            if (!$vitals::enabled($this->config,'rum') || !$this->consent() ||
                !$vitals::acceptedRequest((array)$this->request->server,$base)) {
                $this->response->setStatusCode(403);
                $this->response->setOutput('{"accepted":false}');
                return;
            }
            $this->load->model('setting/extension');
            $installed=$this->model_setting_extension->getExtensions('analytics');
            if (!in_array('codecart_vitals',array_column($installed,'code'),true)) {
                $this->response->setStatusCode(403);
                $this->response->setOutput('{"accepted":false}');
                return;
            }
            $raw=file_get_contents('php://input',false,null,0,513);
            $payload=is_string($raw)?$vitals::acceptedPayload($raw):[];
            if (!$payload) {
                $this->response->setStatusCode(400);
                $this->response->setOutput('{"accepted":false}');
                return;
            }
            // Lock contention and quota are best-effort dropped samples, not retry requests.
            $accepted=$this->storage()->recordRum($payload);
            $this->response->setOutput($accepted?'{"accepted":true}':'{"accepted":false}');
        } catch (\Throwable $ignored) {
            $this->response->setOutput('{"accepted":false}');
        }
    }
}
