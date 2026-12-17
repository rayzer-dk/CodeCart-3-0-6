<?php
class ControllerCronSearchIndex extends Controller {
    public function index($args=array()) {
        $secret=(string)$this->config->get('codecart_scheduler_key');
        $token=$args['_codecart_search_dispatch'] ?? null;
        if ($secret==='' || !is_string($token) || !hash_equals(hash_hmac('sha256','cron/search_index',$secret),$token)) {
            return ['success'=>false,'message'=>'Scheduler only'];
        }
        if (($args['_codecart_search_source'] ?? '')==='visitor') { return ['success'=>true,'message'=>'Search indexing requires server Cron.']; }
        $result=\CodeCart\Core\SearchIndex::automaticStep($this->db);
        if ($result['status']!=='ok') { return ['success'=>true,'message'=>'Search index: '.$result['status']]; }
        return ['success'=>true,'message'=>'Search index: store '.$result['store_id'].', language '.$result['language_id'].', indexed '.$result['indexed']];
    }
}
