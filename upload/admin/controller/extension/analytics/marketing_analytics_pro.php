<?php
class ControllerExtensionAnalyticsMarketingAnalyticsPro extends Controller {
    private const CODE='analytics_marketing_analytics_pro';
    private const ROUTE='extension/analytics/marketing_analytics_pro';

    private function allowed(bool $modify=false): bool {
        $token=$this->session->data['user_token'] ?? '';
        $given=$this->request->get['user_token'] ?? '';
        return is_string($token) && $token!=='' && is_string($given) && hash_equals($token,$given) && $this->user->hasPermission($modify?'modify':'access',self::ROUTE);
    }

    public function install(): void {
        if (!$this->allowed(true)) { return; }
        $this->db->query("CREATE TABLE IF NOT EXISTS ".DB_PREFIX."codecart_order_campaign (order_id INT UNSIGNED NOT NULL,store_id INT UNSIGNED NOT NULL,first_source VARCHAR(160) NOT NULL DEFAULT '',last_source VARCHAR(160) NOT NULL DEFAULT '',medium VARCHAR(160) NOT NULL DEFAULT '',campaign VARCHAR(160) NOT NULL DEFAULT '',attribution TEXT NOT NULL,date_added DATETIME NOT NULL,PRIMARY KEY(order_id),KEY store_date(store_id,date_added),KEY expiry(date_added)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->load->model('setting/setting');
        $this->model_setting_setting->editSetting(self::CODE,[self::CODE.'_status'=>0],0);
        (new \CodeCart\Core\Scheduler($this->registry))->register('codecart.marketing.cleanup','cron/marketing_analytics',86400,true);
    }

    public function uninstall(): void {
        if (!$this->allowed(true)) { return; }
        // Stop collection for all stores. Retain existing reports until ordinary expiry.
        $this->db->query("DELETE FROM ".DB_PREFIX."setting WHERE code='".self::CODE."'");
    }

    public function index(): void {
        if (!$this->allowed()) { $this->response->setStatusCode(403); return; }
        $this->load->language(self::ROUTE);
        $this->load->model('setting/setting');
        $this->load->model('setting/store');
        $this->load->model('setting/extension');
        if (!in_array('marketing_analytics_pro',$this->model_setting_extension->getInstalled('analytics'),true)) { $this->response->setStatusCode(403); return; }
        $store=max(0,(int)($this->request->get['store_id'] ?? 0));
        if ($store && !$this->model_setting_store->getStore($store)) { $this->response->setStatusCode(404); return; }
        $data=[];
        foreach (['heading_title','text_help','text_enabled','text_disabled','text_report','column_first','column_source','column_medium','column_campaign','column_orders','column_revenue','column_currency','button_save','button_cancel','text_empty','error_permission','text_success'] as $key) { $data[$key]=$this->language->get($key); }
        $this->document->setTitle($data['heading_title']);
        $data['error']=''; $data['success']='';
        $status=self::CODE.'_status';
        if (($this->request->server['REQUEST_METHOD'] ?? '')==='POST') {
            if (!$this->allowed(true)) { $data['error']=$data['error_permission']; }
            else {
                $this->model_setting_setting->editSetting(self::CODE,[$status=>($this->request->post['enabled'] ?? '')==='1'?1:0],$store);
                $data['success']=$data['text_success'];
            }
        }
        $data['enabled']=(bool)$this->model_setting_setting->getSettingValue($status,$store);
        $data['can_modify']=$this->allowed(true);
        $data['action']=$this->url->link(self::ROUTE,'user_token='.$this->session->data['user_token'].'&store_id='.$store,true);
        $data['cancel']=$this->url->link('marketplace/extension','user_token='.$this->session->data['user_token'].'&type=analytics',true);
        $data['rows']=[];
        $settings=$this->model_setting_setting->getSetting('config',$store);
        $statuses=$settings['config_complete_status'] ?? $this->config->get('config_complete_status');
        $statuses=is_array($statuses)?array_values(array_filter(array_map('intval',$statuses))):[];
        if ($statuses) {
            $data['rows']=$this->db->query("SELECT a.first_source,a.last_source,a.medium,a.campaign,o.currency_code,COUNT(*) AS orders,ROUND(SUM(o.total*o.currency_value),2) AS revenue FROM ".DB_PREFIX."codecart_order_campaign a JOIN `".DB_PREFIX."order` o ON o.order_id=a.order_id AND o.store_id=a.store_id WHERE a.store_id=".$store." AND a.date_added>=DATE_SUB(NOW(),INTERVAL 90 DAY) AND o.order_status_id IN (".implode(',',$statuses).") GROUP BY a.first_source,a.last_source,a.medium,a.campaign,o.currency_code ORDER BY orders DESC LIMIT 100")->rows;
        }
        foreach (['header'=>'common/header','column_left'=>'common/column_left','footer'=>'common/footer'] as $key=>$route) { $data[$key]=$this->load->controller($route); }
        $this->response->setOutput($this->load->view(self::ROUTE,$data));
    }
}
