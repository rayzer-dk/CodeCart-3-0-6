<?php
class ControllerCronMarketingAnalytics extends Controller {
    public function index($args=array()) {
        $secret=(string)$this->config->get('codecart_scheduler_key');
        $token=$args['_codecart_marketing_dispatch'] ?? null;
        if ($secret==='' || !is_string($token) || !hash_equals(hash_hmac('sha256','cron/marketing_analytics',$secret),$token)) { return ['success'=>false,'message'=>'Scheduler only']; }
        return ['success'=>true,'message'=>'Expired campaign records: '.\CodeCart\Core\CampaignAttribution::purge($this->registry)];
    }
}
