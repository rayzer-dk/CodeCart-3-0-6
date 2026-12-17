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
        \CodeCart\Core\CampaignSpend::install($this->db);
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
        foreach (['heading_title','text_help','text_enabled','text_disabled','text_report','column_first','column_source','column_medium','column_campaign','column_orders','column_revenue','column_currency','button_save','button_cancel','text_empty','error_permission','text_success','text_period','text_days','text_search','button_filter','column_average','text_limit','text_store','text_spend','text_spend_help','button_import','column_cost','column_roas','text_spend_error','text_spend_imported','text_no_cost','text_webmcp','text_webmcp_help'] as $key) { $data[$key]=$this->language->get($key); }
        $this->document->setTitle($data['heading_title']);
        $data['error']=''; $data['success']='';
        \CodeCart\Core\CampaignSpend::install($this->db);
        $status=self::CODE.'_status';
        if (($this->request->server['REQUEST_METHOD'] ?? '')==='POST') {
            if (!$this->allowed(true)) { $data['error']=$data['error_permission']; }
            elseif (($this->request->post['operation'] ?? '')==='import_spend') {
                try {
                    $csv=$this->request->post['spend_csv'] ?? null;
                    if (!is_string($csv)) { throw new \InvalidArgumentException('CSV required'); }
                    $count=\CodeCart\Core\CampaignSpend::import($this->db,$store,$csv);
                    $data['success']=sprintf($data['text_spend_imported'],$count);
                } catch (\Throwable $e) { $data['error']=$data['text_spend_error']; $this->log->write('Campaign spend import: '.get_class($e)); }
            }
            else {
                $this->model_setting_setting->editSetting(self::CODE,[$status=>($this->request->post['enabled'] ?? '')==='1'?1:0],$store);
                $data['success']=$data['text_success'];
            }
        }
        $data['enabled']=(bool)$this->model_setting_setting->getSettingValue($status,$store);
        $data['can_modify']=$this->allowed(true);
        $data['action']=$this->url->link(self::ROUTE,'user_token='.$this->session->data['user_token'].'&store_id='.$store,true);
        $data['cancel']=$this->url->link('marketplace/extension','user_token='.$this->session->data['user_token'].'&type=analytics',true);
        $days = $this->request->get['days'] ?? '90';
        $data['days'] = is_scalar($days) && in_array((string)$days,['7','30','90'],true) ? (int)$days : 90;
        $data['search'] = is_string($this->request->get['search'] ?? null) ? mb_substr(trim($this->request->get['search']),0,100,'UTF-8') : '';
        $data['filter_token'] = $this->session->data['user_token'];
        $data['action']=$this->url->link(self::ROUTE,'user_token='.$data['filter_token'].'&store_id='.$store.'&days='.$data['days'].'&search='.rawurlencode($data['search']),true);
        $data['store_id'] = $store;
        $data['stores']=array_merge([['store_id'=>0,'name'=>(string)$this->config->get('config_name')]],$this->model_setting_store->getStores());
        $data['rows']=[];
        $data['totals']=[];
        $data['webmcp_rows']=[];
        $settings=$this->model_setting_setting->getSetting('config',$store);
        $statuses=$settings['config_complete_status'] ?? $this->config->get('config_complete_status');
        $statuses=is_array($statuses)?array_values(array_filter(array_map('intval',$statuses))):[];
        if ($statuses) {
            $where = " FROM ".DB_PREFIX."codecart_order_campaign a JOIN `".DB_PREFIX."order` o ON o.order_id=a.order_id AND o.store_id=a.store_id WHERE a.store_id=".$store." AND a.date_added>=DATE_SUB(CURDATE(),INTERVAL ".($data['days']-1)." DAY) AND a.date_added<DATE_ADD(CURDATE(),INTERVAL 1 DAY) AND o.order_status_id IN (".implode(',',$statuses).")";
            // The marker is evidence of a recent matching WebMCP cart action, not an AI identity claim.
            $data['webmcp_rows']=$this->db->query("SELECT o.currency_code,COUNT(*) AS orders,ROUND(SUM(o.total*o.currency_value),2) AS revenue".$where." AND CASE WHEN JSON_VALID(a.attribution) THEN JSON_EXTRACT(a.attribution,'$.webmcp_cart') ELSE NULL END = 'true' GROUP BY o.currency_code ORDER BY o.currency_code")->rows;
            $where.=" AND a.last_source<>''";
            if ($data['search'] !== '') {
                $term = $this->db->escape(str_replace(['!','%','_'],['!!','!%','!_'],$data['search']));
                $conditions = [];
                foreach (['first_source','last_source','medium','campaign'] as $field) { $conditions[] = "a.".$field." LIKE '%".$term."%' ESCAPE '!'"; }
                $where .= ' AND ('.implode(' OR ',$conditions).')';
            }
            $data['totals']=$this->db->query("SELECT o.currency_code,COUNT(*) AS orders,ROUND(SUM(o.total*o.currency_value),2) AS revenue,ROUND(AVG(o.total*o.currency_value),2) AS average".$where." GROUP BY o.currency_code ORDER BY o.currency_code")->rows;
            $data['rows']=$this->db->query("SELECT a.first_source,a.last_source,a.medium,a.campaign,o.currency_code,COUNT(*) AS orders,ROUND(SUM(o.total*o.currency_value),2) AS revenue,ROUND(AVG(o.total*o.currency_value),2) AS average".$where." GROUP BY a.first_source,a.last_source,a.medium,a.campaign,o.currency_code ORDER BY orders DESC,a.last_source,a.campaign LIMIT 100")->rows;
        }
        $data['spend_rows']=\CodeCart\Core\CampaignSpend::report($this->db,$store,$data['days'],$statuses,$data['search']);
        foreach (['header'=>'common/header','column_left'=>'common/column_left','footer'=>'common/footer'] as $key=>$route) { $data[$key]=$this->load->controller($route); }
        $this->response->setOutput($this->load->view(self::ROUTE,$data));
    }
}
