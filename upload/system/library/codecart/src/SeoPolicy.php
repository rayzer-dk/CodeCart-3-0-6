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

    /** Google supports ISO 639-1 languages, optional ISO 15924 script
     * and ISO 3166-1 alpha-2 region. Reject reserved/invalid codes.
     * Blank means use the installed language code; x-default is automatic.
     */
    public static function normalizeHreflangs(string $raw): ?array {
        if (strlen($raw)>512) { return null; }
        $languages=explode(' ','aa ab ae af ak am an ar as av ay az ba be bg bh bi bm bn bo br bs ca ce ch co cr cs cu cv cy da de dv dz ee el en eo es et eu fa ff fi fj fo fr fy ga gd gl gn gu gv ha he hi ho hr ht hu hy hz ia id ie ig ii ik io is it iu ja jv ka kg ki kj kk kl km kn ko kr ks ku kv kw ky la lb lg li ln lo lt lu lv mg mh mi mk ml mn mr ms mt my na nb nd ne ng nl nn no nr nv ny oc oj om or os pa pi pl ps pt qu rm rn ro ru rw sa sc sd se sg si sk sl sm sn so sq sr ss st su sv sw ta te tg th ti tk tl tn to tr ts tt tw ty ug uk ur uz ve vi vo wa wo xh yi yo za zh zu');
        $regions=explode(' ','AD AE AF AG AI AL AM AO AQ AR AS AT AU AW AX AZ BA BB BD BE BF BG BH BI BJ BL BM BN BO BQ BR BS BT BV BW BY BZ CA CC CD CF CG CH CI CK CL CM CN CO CR CU CV CW CX CY CZ DE DJ DK DM DO DZ EC EE EG EH ER ES ET FI FJ FK FM FO FR GA GB GD GE GF GG GH GI GL GM GN GP GQ GR GS GT GU GW GY HK HM HN HR HT HU ID IE IL IM IN IO IQ IR IS IT JE JM JO JP KE KG KH KI KM KN KP KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MF MG MH MK ML MM MN MO MP MQ MR MS MT MU MV MW MX MY MZ NA NC NE NF NG NI NL NO NP NR NU NZ OM PA PE PF PG PH PK PL PM PN PR PS PT PW PY QA RE RO RS RU RW SA SB SC SD SE SG SH SI SJ SK SL SM SN SO SR SS ST SV SX SY SZ TC TD TF TG TH TJ TK TL TM TN TO TR TT TV TW TZ UA UG UM US UY UZ VA VC VE VG VI VN VU WF WS YE YT ZA ZM ZW');
        $scripts=explode(' ','Arab Armn Beng Bopo Brai Cyrl Deva Ethi Geor Grek Gujr Guru Hang Hani Hans Hant Hebr Hira Jpan Kana Khmr Knda Kore Laoo Latn Mlym Mong Mymr Orya Sinh Taml Telu Thaa Thai Tibt Zyyy');
        $raw=trim($raw);
        if ($raw==='') { return array(); }
        $out=array();
        foreach (preg_split('/[\s,;]+/',$raw,-1,PREG_SPLIT_NO_EMPTY) as $token) {
            if (!preg_match('/^([a-z]{2})(?:-([a-z]{4}))?(?:-([a-z]{2}))?$/iD',$token,$m)) { return null; }
            $lang=strtolower($m[1]); $script=ucfirst(strtolower($m[2]??'')); $region=strtoupper($m[3]??'');
            if (!in_array($lang,$languages,true)||($script!==''&&!in_array($script,$scripts,true))||($region!==''&&!in_array($region,$regions,true))) { return null; }
            $code=$lang.($script!==''?'-'.$script:'').($region!==''?'-'.$region:'');
            $out[strtolower($code)]=$code;
            if (count($out)>16) { return null; }
        }
        return array_values($out);
    }

    public function languageHreflangs(int $id,string $code): array {
        $raw=(string)$this->config->get('codecart_hreflang_'.$id);
        $codes=self::normalizeHreflangs($raw);
        if ($raw!=='' && $codes===null) { return array(); }
        if ($codes) { return $codes; }
        return self::normalizeHreflangs(str_replace('_','-',$code))??array();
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
