<?php
namespace CodeCart\Core;

final class SeoPolicy {
    private $config;
    private $registry;
    public function __construct($registry) { $this->registry=$registry; $this->config=$registry->get('config'); }

    public static function pageNumber($raw): int {
        if (!is_int($raw) && !is_string($raw)) { return 1; }
        if (!preg_match('/^[0-9]+$/D',(string)$raw)) { return 1; }
        return max(1,min(2147483647,(int)$raw));
    }

    /** Empty first pages are valid. Invalid syntax and non-existent pages
     * are separate from canonical normalization of page=0, 1 or leading zeros.
     */
    public function paginationDecision($raw,int $total,int $limit): array {
        $mode=(string)$this->config->get('config_seo_pagination_mode');
        if (!in_array($mode,array('404','301','legacy'),true)) { $mode='404'; }
        $last=max(1,(int)ceil(max(0,$total)/max(1,$limit)));
        $page=self::pageNumber($raw);
        if ($raw===null) { return array('status'=>200,'page'=>1,'last'=>$last); }
        $valid=(is_int($raw)||is_string($raw))&&preg_match('/^[0-9]+$/D',(string)$raw);
        if (!$valid) { return array('status'=>$mode==='legacy'?200:404,'page'=>1,'last'=>$last,'invalid'=>true); }
        $digits=ltrim((string)$raw,'0');
        $outOfRange=strlen($digits)>strlen((string)$last)||(strlen($digits)===strlen((string)$last)&&strcmp($digits,(string)$last)>0);
        if ($outOfRange) {
            return array('status'=>$mode==='legacy'?200:($mode==='301'?301:404),'page'=>$mode==='301'?$last:$page,'last'=>$last,'invalid'=>true);
        }
        if ($page===1 || (string)$raw!==(string)$page) { return array('status'=>301,'page'=>$page,'last'=>$last); }
        return array('status'=>200,'page'=>$page,'last'=>$last);
    }

    /** Reuse the listing's count; never issue a pagination-specific SQL query.
     * Only canonical GET/HEAD navigation is redirected. Preserve legitimate
     * presentation and filtering parameters without forwarding arbitrary input.
     */
    public function handlePagination(string $route,$raw,int $total,int $limit): bool {
        if ($raw===null) { return false; }
        $request=$this->registry->get('request');
        $method=strtoupper((string)($request->server['REQUEST_METHOD']??'GET'));
        if (!in_array($method,array('GET','HEAD'),true) || strtolower((string)($request->server['HTTP_X_REQUESTED_WITH']??''))==='xmlhttprequest') { return false; }
        $decision=$this->paginationDecision($raw,$total,$limit);
        $document=$this->registry->get('document');
        if ($decision['status']===200) {
            if (!empty($decision['invalid'])) { $document->setRobots('noindex,follow'); }
            return false;
        }
        $response=$this->registry->get('response');
        if ($decision['status']===301) {
            $params=array();
            $allowed=array('path','manufacturer_id','blog_category_id','filter','sort','order','limit','search','tag','description','category_id','sub_category');
            foreach ($request->get as $key=>$value) {
                if (is_scalar($value) && (in_array($key,$allowed,true)||in_array($key,$this->trackingParams(),true)||preg_match('/^utm_[a-z0-9_]+$/i',(string)$key))) { $params[$key]=html_entity_decode((string)$value,ENT_QUOTES,'UTF-8'); }
            }
            if ($decision['page']>1) { $params['page']=$decision['page']; }
            $response->redirect($this->registry->get('url')->link($route,http_build_query($params,'','&')),301);
            return true;
        }
        $document->setRobots('noindex,follow');
        $document->removeLinksByRel('canonical');
        $response->setStatusCode(404);
        // Use the ordinary error layout rather than loading listing modules.
        $request->get['route']='error/not_found';
        $this->registry->get('load')->controller('error/not_found');
        return true;
    }

    public function category(int $categoryId, array $query): array {
        $filter=$this->normalizeFilter(isset($query['filter'])?(string)$query['filter']:'');
        $page=max(1,(int)($query['page']??1));
        $presentation=isset($query['sort']) || isset($query['order']) || isset($query['limit']);
        $mode=(string)$this->config->get('config_seo_filter_index_mode');
        if (!in_array($mode,array('noindex','allowlist','legacy'),true)) $mode='noindex';
        $filterIndexable=false;
        if ($filter!=='' && $mode==='allowlist') $filterIndexable=$this->allowlisted($categoryId,$filter);
        if ($mode==='legacy') return array('managed'=>false,'noindex'=>false,'canonical_filter'=>$filter,'canonical_page'=>$page);
        $noindex=false;
        if ($filter!=='' && !$filterIndexable) $noindex=true;
        if ($presentation && (int)$this->config->get('config_seo_presentation_noindex')!==0) $noindex=true;
        return array(
            'managed'=>true,
            'noindex'=>$noindex,
            'canonical_filter'=>($filterIndexable?$filter:''),
            'canonical_page'=>($filter!=='' && !$filterIndexable ? 1 : $page),
            'filter_indexable'=>$filterIndexable,
            'presentation'=>$presentation
        );
    }

    public function normalizeFilter(string $filter): string {
        $ids=array(); foreach(explode(',',$filter) as $id){$id=(int)$id;if($id>0)$ids[$id]=$id;}
        if(!$ids)return ''; sort($ids,SORT_NUMERIC); return implode(',',$ids);
    }

    public function trackingParams(): array {
        return array('gclid','dclid','fbclid','msclkid','yclid','_ga','mc_cid','mc_eid');
    }

    private function allowlisted(int $categoryId,string $filter): bool {
        if($categoryId<1||$filter==='')return false;
        $wanted=$categoryId.':'.$filter;
        $raw=(string)$this->config->get('config_seo_filter_allowlist');
        foreach(preg_split('/\\R/u',$raw) as $line){$line=trim((string)$line);if($line===''||strpos($line,':')===false)continue;list($cat,$ids)=array_map('trim',explode(':',$line,2));if((int)$cat!==$categoryId)continue;if($categoryId.':'.$this->normalizeFilter($ids)===$wanted)return true;}
        return false;
    }
}
