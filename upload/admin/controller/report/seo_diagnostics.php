<?php
class ControllerReportSeoDiagnostics extends Controller {
    private const ROUTE = 'report/seo_diagnostics';

    private function readFile(string $key, int $max = 500000): string {
        $file = $this->request->files[$key] ?? [];
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null) || (int)($file['size'] ?? 0)<1 || (int)($file['size'] ?? 0)>$max || !is_uploaded_file($file['tmp_name'])) {
            throw new \InvalidArgumentException('file');
        }
        $content = file_get_contents($file['tmp_name'], false, null, 0, $max+1);
        if (!is_string($content) || strlen($content)>$max) { throw new \InvalidArgumentException('file'); }
        return $content;
    }

    private function link(string $route, string $token, string $query=''): string {
        return str_replace('&amp;', '&', $this->url->link($route, 'user_token=' . rawurlencode($token) . $query, true));
    }

    public function index() {
        $token = $this->session->data['user_token'] ?? '';
        $given = $this->request->get['user_token'] ?? '';
        if (!is_string($given) || !is_string($token) || $token === '' || !hash_equals($token,$given) || $this->registry->get('codecart_mfa_pending') || !$this->user->hasPermission('access','design/seo_url')) {
            $this->response->setStatusCode(403);
            $this->response->setOutput($this->load->controller('error/permission'));
            return;
        }

        require_once DIR_SYSTEM . 'library/codecart/src/SeoDiagnostics.php';
        $data=$this->load->language(self::ROUTE);
        $this->document->setTitle($this->language->get('heading_title'));
        $this->load->model('setting/store');
        $base=defined('HTTPS_CATALOG') && HTTPS_CATALOG ? HTTPS_CATALOG : HTTP_CATALOG;
        $stores=[0=>['name'=>$this->config->get('config_name'),'base'=>$base]];
        foreach ($this->model_setting_store->getStores() as $row) {
            $stores[(int)$row['store_id']]=['name'=>$row['name'],'base'=>!empty($row['ssl'])?$row['ssl']:$row['url']];
        }
        $posted=($this->request->server['REQUEST_METHOD'] ?? '')==='POST';
        $input=$posted ? $this->request->post : $this->request->get;
        $selected=$input['store_id']??'0';
        if (!is_scalar($selected) || !ctype_digit((string)$selected) || !isset($stores[(int)$selected])) {
            $this->response->setStatusCode(400);
            $this->response->setOutput($this->language->get('error_store'));
            return;
        }
        $store=(int)$selected;
        $data['store_id']=$store;
        $data['stores']=$stores;
        $data['base']=$stores[$store]['base'];
        $data['action']=$this->link(self::ROUTE,$token);
        $data['user_token']=$token;
        $data['breadcrumbs']=[
            ['text'=>$this->language->get('text_home'),'href'=>$this->link('common/dashboard',$token)],
            ['text'=>$this->language->get('heading_title'),'href'=>$data['action']]
        ];
        $data['error_warning']='';
        $data['result']=null;
        $data['crawl']=null;
        $data['inspection']=null;
        foreach (['current_start','current_end','previous_start','previous_end'] as $key) {
            $value=$input[$key]??'';
            $data[$key]=is_string($value) && strlen($value)<=10 ? $value : '';
        }
        $links=[
            ['label'=>'text_products','route'=>'catalog/product','permission'=>'catalog/product'],
            ['label'=>'text_categories','route'=>'catalog/category','permission'=>'catalog/category'],
            ['label'=>'text_manufacturers','route'=>'catalog/manufacturer','permission'=>'catalog/manufacturer'],
            ['label'=>'text_information','route'=>'catalog/information','permission'=>'catalog/information'],
            ['label'=>'text_articles','route'=>'blog/article','permission'=>'blog/article'],
            ['label'=>'text_blog_categories','route'=>'blog/category','permission'=>'blog/category'],
            ['label'=>'text_seo_urls','route'=>'design/seo_url','permission'=>'design/seo_url'],
            ['label'=>'text_lost_urls','route'=>'report/lost_url','permission'=>'report/online','query'=>'&store_id='.$store],
            ['label'=>'text_relations','route'=>'catalog/relation','permission'=>'catalog/relation'],
            ['label'=>'text_sitemap','route'=>'extension/feed/google_sitemap','permission'=>'extension/feed/google_sitemap'],
            ['label'=>'text_merchant','route'=>'extension/feed/google_base','permission'=>'extension/feed/google_base']
        ];
        if (is_file(DIR_APPLICATION . 'controller/extension/analytics/codecart_vitals.php')) {
            $links[]=['label'=>'text_vitals','route'=>'extension/analytics/codecart_vitals','permission'=>'extension/analytics/codecart_vitals','query'=>'&store_id='.$store];
        }
        $data['links']=[];
        foreach ($links as $link) {
            if ($this->user->hasPermission('access',$link['permission'])) {
                $data['links'][$link['label']]=$this->link($link['route'],$token,$link['query']??'');
            }
        }

        if ($posted) {
            try {
                // Reports are parsed only on an explicit upload. No credentials, scheduled traffic or persistent copies.
                if (($input['confirm_scope']??null)!=='1' || !\CodeCart\Core\SeoDiagnostics::belongs($data['base'],$data['base'])) {
                    throw new \InvalidArgumentException('scope');
                }
                $operation=$input['operation']??'';
                if ($operation==='compare') {
                    $data['result']=\CodeCart\Core\SeoDiagnostics::compare($this->readFile('current_file'),$this->readFile('previous_file'),[$data['current_start'],$data['current_end']],[$data['previous_start'],$data['previous_end']],$data['base']);
                } elseif ($operation==='crawl') {
                    $data['crawl']=\CodeCart\Core\SeoDiagnostics::crawl($this->readFile('crawl_file',3000000),$data['base']);
                } elseif ($operation==='inspection') {
                    $url=\CodeCart\Core\SeoDiagnostics::inspectionRequestUrl($input['inspection_url']??'');
                    $data['inspection']=\CodeCart\Core\SeoDiagnostics::inspection($this->readFile('inspection_file'),$url,$data['base']);
                } else { throw new \InvalidArgumentException('file'); }
            } catch (\InvalidArgumentException $e) {
                $reason=$e->getMessage();
                $data['error_warning']=$this->language->get('error_' . (in_array($reason,['file','dates','header','rows','metrics','store','crawl','scope','inspection'],true)?$reason:'file'));
            } catch (\Throwable $e) {
                $data['error_warning']=$this->language->get('error_file');
            }
        }

        $data['header']=$this->load->controller('common/header');
        $data['column_left']=$this->load->controller('common/column_left');
        $data['footer']=$this->load->controller('common/footer');
        $this->response->addHeader('Cache-Control: no-store');
        $this->response->setOutput($this->load->view(self::ROUTE,$data));
    }
}
