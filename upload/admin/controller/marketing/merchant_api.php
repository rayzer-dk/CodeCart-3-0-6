<?php
class ControllerMarketingMerchantApi extends Controller {
    private const PERMISSION = 'extension/feed/google_base';

    public function index() {
        $t=$this->load->language('marketing/merchant_api');
        $this->document->setTitle($t['heading_title']);
        if (!$this->user->hasPermission('access',self::PERMISSION)) {
            return $this->load->controller('error/permission');
        }
        require_once DIR_SYSTEM.'library/codecart/src/MerchantApiProfile.php';
        $this->load->model('setting/store');
        $this->load->model('setting/setting');
        $this->load->model('localisation/language');
        $this->load->model('localisation/currency');
        $root=dirname(rtrim(DIR_APPLICATION,'/\\'));
        $stores=[0=>['name'=>(string)$this->config->get('config_name'),'url'=>defined('HTTPS_CATALOG')?HTTPS_CATALOG:HTTP_CATALOG]];
        foreach ($this->model_setting_store->getStores() as $store) {
            $stores[(int)$store['store_id']]=['name'=>$store['name'],'url'=>$store['ssl']?:$store['url']];
        }
        $languages=[];
        $languageSettings=$this->model_localisation_language->getLanguages();
        foreach ($languageSettings as $code=>$lang) {
            if (!empty($lang['status']) && preg_match('/^[a-z]{2}(?:-[a-z0-9]{2,8})?$/D',$code)) { $languages[$code]=$lang['name']; }
        }
        $storeValue=$this->request->get['store_id'] ?? '0';
        $store=is_scalar($storeValue) && ctype_digit((string)$storeValue)?(int)$storeValue:0;
        if (!isset($stores[$store])) { $store=0; }
        $locale=$this->request->get['locale'] ?? (string)$this->config->get('config_language');
        if (!is_string($locale) || !isset($languages[$locale])) { $locale=(string)array_key_first($languages); }
        $feed=$this->model_setting_setting->getSetting('feed_google_base',$store);
        $global=$this->model_setting_setting->getSetting('feed_google_base',0);
        $storeSettings=$this->model_setting_setting->getSetting('config',$store);
        $feedEnabled=(bool)($feed['feed_google_base_status'] ?? $global['feed_google_base_status'] ?? false);
        $currency=strtoupper((string)($feed['feed_google_base_currency'] ?? $global['feed_google_base_currency'] ?? ''));
        $currencies=$this->model_localisation_currency->getCurrencies();
        if (empty($currencies[$currency]['status'])) { $currency=(string)($storeSettings['config_currency'] ?? $this->config->get('config_currency')); }
        $url=rtrim($stores[$store]['url'],'/').'/';
        $langdir=$this->model_setting_setting->getSetting('langdir',$store);
        $externalPrefix=(bool)($langdir['langdir_status'] ?? $this->config->get('langdir_status'));
        $languagePrefixes=[];
        $defaultLocale=(string)($storeSettings['config_language'] ?? $this->config->get('config_language'));
        $langdirOff=(bool)($langdir['langdir_off'] ?? $this->config->get('langdir_off'));
        $langdirDirs=(array)($langdir['langdir_dir'] ?? $this->config->get('langdir_dir'));
        foreach ($languages as $code => $name) {
            $lang=$languageSettings[$code];
            $candidate=$externalPrefix
                ? (($langdirOff && $code===$defaultLocale) ? '' : ($langdirDirs[(int)($lang['language_id'] ?? 0)] ?? ''))
                : ($lang['url_prefix'] ?? '');
            $candidate=strtolower(trim(is_scalar($candidate)?(string)$candidate:'', " /"));
            $languagePrefixes[$code]=preg_match('/^[a-z0-9][a-z0-9-]{0,31}$/D',$candidate)?'/'.$candidate.'/':$t['text_prefix_none'];
        }
        $languagePrefix=$languagePrefixes[$locale] ?? $t['text_prefix_none'];
        $feedUrl=(filter_var($url,FILTER_VALIDATE_URL) && parse_url($url,PHP_URL_SCHEME)==='https')?$url.'index.php?route=extension/feed/google_base&lang='.rawurlencode($locale):'';
        $storeCurrency=strtoupper((string)($storeSettings['config_currency'] ?? $this->config->get('config_currency')));

        $token=(string)$this->session->data['user_token'];
        $query='user_token='.rawurlencode($token).'&store_id='.$store.'&locale='.rawurlencode($locale);
        $data=['t'=>$t,'stores'=>$stores,'languages'=>$languages,'store_id'=>$store,'locale'=>$locale,'currency'=>$currency,
            'store_url'=>$url,'language_prefix'=>$languagePrefix,'language_prefixes'=>$languagePrefixes,'store_currency'=>$storeCurrency,'currency_mismatch'=>$currency!==$storeCurrency,'feed_enabled'=>$feedEnabled,'can_modify'=>$this->user->hasPermission('modify',self::PERMISSION),
            'action'=>$this->url->link('marketing/merchant_api',$query,true),'user_token'=>$token,
            'back'=>$this->url->link('marketplace/extension','user_token='.$token.'&type=feed',true),
            'native_feed'=>$this->url->link('extension/feed/google_base','user_token='.$token,true),
            'message'=>'','error'=>'','profile'=>['account_id'=>'','data_source_id'=>'','feed_label'=>'','batch_size'=>50,'enabled'=>false],
            'report'=>['status'=>'not_configured'],'cron'=>'','feed_url'=>$feedUrl,'configured'=>false];
        if (empty($this->session->data['merchant_api_csrf'])) { $this->session->data['merchant_api_csrf']=bin2hex(random_bytes(24)); }
        $data['csrf']=$this->session->data['merchant_api_csrf'];
        $flashKey='merchant_api_'.$store.'_'.$locale;
        if (isset($this->session->data[$flashKey])) {
            $data['message']=(string)$this->session->data[$flashKey];
            unset($this->session->data[$flashKey]);
        }
        try {
            $directory=\CodeCart\Core\MerchantApiProfile::directory(DIR_STORAGE,$root,(string)($this->request->server['DOCUMENT_ROOT'] ?? ''));
            $profile=new \CodeCart\Core\MerchantApiProfile($directory,$store,$locale);
            $data['cron']='php '.escapeshellarg($root.'/system/cli/merchant_api_sync.php').' '.escapeshellarg($profile->configPath()).' tick';
            $config=$profile->read();
            if ($config!==null) { $data['profile']=$config; }
            if (($this->request->server['REQUEST_METHOD'] ?? '')==='POST') {
                $post=$this->request->post;
                if (!$data['can_modify'] || !is_string($post['csrf'] ?? null) || !hash_equals($data['csrf'],$post['csrf'])) {
                    throw new RuntimeException($t['error_permission']);
                }
                $operation=$post['operation'] ?? '';
                if ($operation==='save') {
                    $enabled=($post['enabled'] ?? '')==='1';
                    if ($enabled && !$feedEnabled) { throw new RuntimeException($t['error_feed']); }
                    $key=null;
                    $upload=$this->request->files['service_account_key'] ?? [];
                    if (($upload['error'] ?? UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE) {
                        if (!codecart_is_https($this->request->server) || ($upload['error'] ?? null)!==UPLOAD_ERR_OK ||
                            !is_string($upload['tmp_name'] ?? null) || !is_uploaded_file($upload['tmp_name']) ||
                            filesize($upload['tmp_name'])>65536) {
                            throw new RuntimeException($t['error_key']);
                        }
                        $key=file_get_contents($upload['tmp_name']);
                        if (!is_string($key)) { throw new RuntimeException($t['error_key']); }
                    }
                    $batch=$post['batch_size'] ?? '50';
                    if (!is_string($batch) || !ctype_digit($batch) || strlen($batch)>3 || (int)$batch<1 || (int)$batch>200) {
                        throw new RuntimeException($t['error_batch']);
                    }
                    $profile->save(['enabled'=>$enabled,'account_id'=>$post['account_id'] ?? '',
                        'data_source_id'=>$post['data_source_id'] ?? '', 'feed_label'=>$post['feed_label'] ?? '',
                        'store_url'=>$url,'currency'=>$currency,'migration_source_id'=>$post['migration_source_id'] ?? '', 'batch_size'=>(int)$batch,
                        'confirmed'=>($post['confirm_source'] ?? '')==='1'],$key);
                    $data['message']=$t['text_saved'];
                } elseif ($operation==='preview' || $operation==='connection' || $operation==='sync') {
                    if ($config===null) { throw new RuntimeException($t['error_save_first']); }
                    if ($config['store_url']!==$url || $config['currency']!==$currency || !$feedEnabled) {
                        throw new RuntimeException($t['error_feed']);
                    }
                    $result=match ($operation) {
                        'preview'=>$profile->preview(),
                        'connection'=>$profile->checkConnection(),
                        'sync'=>$profile->tick(null,null,true)
                    };
                    $data['message']=$t['state_'.$result['status']] ?? $t['text_finished'];
                    if (isset($result['products'])) { $data['message'].=' · '.$t['text_products'].': '.(int)$result['products']; }
                    if ($operation==='preview' && !empty($result['offer_ids_sample'])) { $data['message'].=' · ID: '.implode(', ',$result['offer_ids_sample']); }
                    if (!empty($result['missing_availability_date'])) { $data['message'].=' · '.$t['text_missing_dates'].': '.(int)$result['missing_availability_date']; }
                } elseif ($operation==='acknowledge' && ($post['confirmed_review'] ?? '')==='1' && is_string($post['offer_id'] ?? null)) {
                    $profile->acknowledgeAbsent($post['offer_id']);
                    $data['message']=$t['text_acknowledged'];
                } else { throw new RuntimeException($t['error_operation']); }
                $this->session->data[$flashKey]=$data['message'];
                $this->response->redirect($data['action'],303);
                return;
            }
            $config=$profile->read();
            if ($config!==null) {
                $data['configured']=true;
                $data['profile']=$config;
                $data['report']=$profile->report();
            }
        } catch (RuntimeException $e) {
            // Core Merchant API errors are sanitized; never return provider response or credential data.
            $data['error']=$e->getMessage();
            if (isset($profile) && ($config ?? null)!==null) {
                $data['configured']=true;
                $data['profile']=$config;
                try { $data['report']=$profile->report(); } catch (RuntimeException $ignored) { $data['report']=['status'=>'error']; }
            }
        } catch (Throwable $e) {
            $data['error']=$t['error_local'];
        }
        $data['heading_title']=$t['heading_title'];
        $data['header']=$this->load->controller('common/header');
        $data['column_left']=$this->load->controller('common/column_left');
        $data['footer']=$this->load->controller('common/footer');
        $this->response->addHeader('Cache-Control: no-store');
        $this->response->setOutput($this->load->view('marketing/merchant_api',$data));
    }
}
