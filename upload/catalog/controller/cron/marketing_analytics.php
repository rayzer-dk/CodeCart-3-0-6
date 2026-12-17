<?php
class ControllerCronMarketingAnalytics extends Controller {
    public function index($args=array()) {
        // The shared scheduler calls this action; no public destructive endpoint.
        if (!defined('CODECART_CLI') && !defined('DIR_CATALOG') && isset($this->request->get['route']) && $this->request->get['route']==='cron/marketing_analytics') { return ['success'=>false,'message'=>'Scheduler only']; }
        return ['success'=>true,'message'=>'Expired campaign records: '.\CodeCart\Core\CampaignAttribution::purge($this->registry)];
    }
}
