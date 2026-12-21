<?php
class ControllerExtensionAnalyticsCodeCartVitals extends Controller {
    private const CODE='analytics_codecart_vitals';
    private const ROUTE='extension/analytics/codecart_vitals';

    private function allowed(bool $modify=false): bool {
        $token=$this->session->data['user_token']??'';
        $given=$this->request->get['user_token']??'';
        return is_string($token) && $token!=='' && is_string($given) && hash_equals($token,$given)
            && $this->user->hasPermission($modify?'modify':'access',self::ROUTE);
    }

    public function uninstall(): void {
        if (!$this->allowed(true)) { return; }
        // Stop every store, retain bounded non-identifying historical aggregates.
        $this->db->query("DELETE FROM ".DB_PREFIX."setting WHERE code='".self::CODE."'");
    }

    public function index(): void {
        if (!$this->allowed()) { $this->response->setStatusCode(403); return; }
        $this->load->language(self::ROUTE);
        $this->load->model('setting/setting');
        $this->load->model('setting/store');
        $this->load->model('setting/extension');
        if (!in_array('codecart_vitals',$this->model_setting_extension->getInstalled('analytics'),true)) {
            $this->response->setStatusCode(403); return;
        }
        $raw=$this->request->get['store_id']??'0';
        if (!is_scalar($raw) || !preg_match('/^[0-9]{1,10}$/D',(string)$raw) || (int)$raw>2147483647) {
            $this->response->setStatusCode(400); return;
        }
        $store=(int)$raw;
        $store_info=$store?$this->model_setting_store->getStore($store):['name'=>$this->config->get('config_name')];
        if (!$store_info) { $this->response->setStatusCode(404); return; }
        $data=[];
        foreach (['heading_title','text_help','text_enabled','text_disabled','text_store','text_report','text_period','text_empty','text_success',
                  'text_crawl','text_crawl_help','text_rum_help','text_consent_notice','text_sample_count','text_approx','text_low_sample',
                  'text_scope','text_all','text_home','text_product','text_listing','text_content','text_filter_settings','text_consent_settings',
                  'entry_rum','entry_crawl','button_save','button_cancel','error_permission','error_storage','text_no_data'] as $key) {
            $data[$key]=$this->language->get($key);
        }
        $this->document->setTitle($data['heading_title']);
        $data['error']='';$data['success']='';
        if (($this->request->server['REQUEST_METHOD']??'')==='POST') {
            if (!$this->allowed(true)) { $data['error']=$data['error_permission']; }
            else {
                $rum=($this->request->post['rum']??'')==='1'?1:0;
                $crawl=($this->request->post['crawl']??'')==='1'?1:0;
                $this->model_setting_setting->editSetting(self::CODE,[
                    self::CODE.'_status'=>($rum||$crawl)?1:0,
                    self::CODE.'_scope'=>$store,
                    self::CODE.'_rum'=>$rum,
                    self::CODE.'_crawl'=>$crawl
                ],$store);
                $data['success']=$data['text_success'];
            }
        }
        $settings=$this->model_setting_setting->getSetting(self::CODE,$store);
        $data['rum']=!empty($settings[self::CODE.'_rum']);
        $data['crawl_enabled']=!empty($settings[self::CODE.'_crawl']);
        $data['can_modify']=$this->allowed(true);
        $token='user_token='.$this->session->data['user_token'];
        $data['action']=$this->url->link(self::ROUTE,$token.'&store_id='.$store,true);
        $data['cancel']=$this->url->link('marketplace/extension',$token.'&type=analytics',true);
        $data['store_name']=(string)$store_info['name'];
        $data['stores']=[];
        foreach (array_merge([['store_id'=>0,'name'=>(string)$this->config->get('config_name')]],$this->model_setting_store->getStores()) as $row) {
            $id=(int)$row['store_id'];
            $data['stores'][]=['name'=>$row['name'],'active'=>$id===$store,'href'=>$this->url->link(self::ROUTE,$token.'&store_id='.$id,true)];
        }
        $data['filter_settings']='';$data['consent_settings']='';
        if (!$store && $this->user->hasPermission('access','setting/setting')) {
            $data['filter_settings']=$this->url->link('setting/setting',$token.'&tab=seopro',true).'#input-seo-filter-index-mode';
            $data['consent_settings']=$this->url->link('setting/setting',$token,true).'#ccp-cookie-settings';
        } elseif ($store && $this->user->hasPermission('access','setting/store')) {
            $data['consent_settings']=$this->url->link('setting/store/edit',$token.'&store_id='.$store,true);
        }
        $data['rows']=[];$data['crawl_rows']=[];$data['crawl_total']=0;
        try {
            $report=(new \CodeCart\Core\WebVitals(DIR_STORAGE.'codecart_vitals/',$store))->report();
            foreach ($report['vitals'] as $scope=>$metrics) {
                $row=['name'=>$this->language->get('text_'.$scope),'metrics'=>[]];
                foreach ($metrics as $name=>$value) {
                    $row['metrics'][]=[
                        'count'=>$value['count'],
                        'upper'=>$value['upper']===null?'':($value['overflow']?'> ':'≤ ').(string)$value['upper'],
                        'unit'=>$name==='CLS'?'':'ms',
                        'small'=>$value['count']>0 && $value['count']<100
                    ];
                }
                $data['rows'][]=$row;
            }
            $data['crawl_total']=$report['crawl']['requests'];
            foreach ($report['crawl'] as $name=>$count) {
                $data['crawl_rows'][]=['name'=>$this->language->get('crawl_'.$name),'count'=>$count];
            }
        } catch (\Throwable $ignored) { $data['error']=$data['error_storage']; }
        foreach (['header'=>'common/header','column_left'=>'common/column_left','footer'=>'common/footer'] as $key=>$route) {
            $data[$key]=$this->load->controller($route);
        }
        $this->response->setOutput($this->load->view(self::ROUTE,$data));
    }
}
