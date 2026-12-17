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
            $secure=!empty($request->server['HTTPS'])&&strtolower((string)$request->server['HTTPS'])!=='off';
            $response->redirect($this->registry->get('url')->link($route,http_build_query($params,'','&'),$secure),301);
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

    /** Validate translations in one indexed lookup. Only paginated alternate
     * listings need one additional grouped count, rather than a query per language.
     */
    public function availableAlternateLanguages(string $route,array $params,array $languageIds): array {
        $ids=array_values(array_unique(array_filter(array_map('intval',$languageIds))));
        if (count($ids)<2) { return $ids; }
        $db=$this->registry->get('db');
        $store=(int)$this->config->get('config_store_id');
        $entityMap=array(
            'product/product'=>array('product','product_id','product_id',true,true),
            'product/category'=>array('category','category_id','path',true,false),
            'product/manufacturer/info'=>array('manufacturer','manufacturer_id','manufacturer_id',false,false),
            'information/information'=>array('information','information_id','information_id',true,false),
            'blog/article'=>array('article','article_id','article_id',true,true),
            'blog/category'=>array('blog_category','blog_category_id','blog_category_id',true,false),
            'information/uni_news_story'=>array('uni_news_story','news_id','news_id',true,false),
            'information/uni_news'=>array('uni_news_category','category_id','news_path',true,false)
        );
        try {
            if (isset($entityMap[$route]) && !($route==='information/uni_news' && empty($params['news_path']))) {
                list($table,$key,$param,$status,$dated)=$entityMap[$route];
                $parts=explode('_',(string)($params[$param]??''));
                $id=(int)end($parts);
                if ($id<1) { return array(); }
                $where="b.".$key."=".$id." AND st.store_id=".$store." AND d.language_id IN (".implode(',',$ids).")";
                if ($status) { $where.=" AND b.status=1"; }
                if ($dated) { $where.=" AND b.date_available<=NOW()"; }
                if ($route==='information/uni_news_story') { $where.=" AND b.date_added<=NOW()"; }
                $q=$db->query("SELECT DISTINCT d.language_id FROM `".DB_PREFIX.$table."` b JOIN `".DB_PREFIX.$table."_description` d ON d.".$key."=b.".$key." JOIN `".DB_PREFIX.$table."_to_store` st ON st.".$key."=b.".$key." WHERE ".$where);
                $ids=array_values(array_intersect($ids,array_map('intval',array_column($q->rows,'language_id'))));
            }
            $page=self::pageNumber($params['page']??null);
            if ($page<=1||count($ids)<2) { return $ids; }
            $blog=in_array($route,array('blog/category','blog/latest'),true);
            if (!$blog&&!in_array($route,array('product/category','product/manufacturer/info','product/special'),true)) { return array(); }
            $table=$blog?'article':'product'; $key=$table.'_id';
            $limit=$blog?(int)$this->config->get('configblog_article_limit'):(int)$this->config->get('theme_'.$this->config->get('config_theme').'_product_limit');
            $offset=($page-1)*max(1,min(10000,$limit));
            $where="b.status=1 AND b.date_available<=NOW() AND st.store_id=".$store." AND d.language_id IN (".implode(',',$ids).")";
            if ($route==='product/category') {
                $parts=explode('_',(string)($params['path']??''));$id=(int)end($parts);
                $where.=" AND EXISTS (SELECT 1 FROM `".DB_PREFIX."category_path` cp JOIN `".DB_PREFIX."product_to_category` p2c ON p2c.category_id=cp.category_id WHERE cp.path_id=".$id." AND p2c.product_id=b.product_id)";
                $filter=$this->normalizeFilter((string)($params['filter']??''));
                if ($filter!=='') {
                    $where.=" AND (SELECT COUNT(DISTINCT f.filter_group_id) FROM `".DB_PREFIX."product_filter` pf JOIN `".DB_PREFIX."filter` f ON f.filter_id=pf.filter_id WHERE pf.product_id=b.product_id AND pf.filter_id IN (".$filter."))=(SELECT COUNT(DISTINCT f.filter_group_id) FROM `".DB_PREFIX."filter` f WHERE f.filter_id IN (".$filter.")) AND EXISTS (SELECT 1 FROM `".DB_PREFIX."product_filter` pf WHERE pf.product_id=b.product_id AND pf.filter_id IN (".$filter."))";
                }
            } elseif ($route==='product/manufacturer/info') {
                $where.=" AND b.manufacturer_id=".(int)($params['manufacturer_id']??0);
            } elseif ($route==='blog/category') {
                $parts=explode('_',(string)($params['blog_category_id']??''));$id=(int)end($parts);
                $where.=" AND EXISTS (SELECT 1 FROM `".DB_PREFIX."article_to_blog_category` a2c WHERE a2c.article_id=b.article_id AND a2c.blog_category_id=".$id.")";
            } elseif ($route==='product/special') {
                $where.=" AND EXISTS (SELECT 1 FROM `".DB_PREFIX."product_special` ps WHERE ps.product_id=b.product_id AND ps.customer_group_id=".(int)$this->config->get('config_customer_group_id')." AND ps.date_start<NOW() AND (ps.date_end<'1000-01-01' OR ps.date_end>NOW()))";
            }
            $q=$db->query("SELECT d.language_id FROM `".DB_PREFIX.$table."` b JOIN `".DB_PREFIX.$table."_description` d ON d.".$key."=b.".$key." JOIN `".DB_PREFIX.$table."_to_store` st ON st.".$key."=b.".$key." WHERE ".$where." GROUP BY d.language_id HAVING COUNT(DISTINCT b.".$key.")>".$offset);
            return array_values(array_intersect($ids,array_map('intval',array_column($q->rows,'language_id'))));
        } catch (\Throwable $e) {
            // Missing legacy/extension tables must not break storefront rendering.
            // Suppress unverified alternatives instead of linking a possible 404.
            return array();
        }
    }

    /** Multiple regional codes for the same language URL are intentional.
     * The same code on different language records, or one URL shared by
     * different language records, is ambiguous and must not be emitted.
     */
    public static function buildHreflangSet(array $candidates,string $current,string $default): array {
        $owners=array();$urls=array();$ambiguous=array();
        $self=$candidates[$current]['href']??'';
        $origin=static function($url) {
            if (!filter_var($url,FILTER_VALIDATE_URL)) { return ''; }
            $p=parse_url($url);
            $scheme=strtolower((string)($p['scheme']??''));
            if (!in_array($scheme,array('http','https'),true)||empty($p['host'])||isset($p['user'])||isset($p['pass'])) { return ''; }
            return $scheme.'://'.strtolower($p['host']).':'.($p['port']??($scheme==='https'?443:80));
        };
        $selfOrigin=$origin($self);
        if ($selfOrigin==='') { return array(); }
        foreach ($candidates as $key=>$candidate) {
            $href=(string)$candidate['href'];
            if ($origin($href)!==$selfOrigin) { $ambiguous[$key]=true;continue; }
            if (isset($urls[$href])&&$urls[$href]!==$key) { $ambiguous[$key]=true;$ambiguous[$urls[$href]]=true; }
            $urls[$href]=$key;
            foreach ($candidate['codes'] as $code) { $owners[strtolower($code)][]=$key; }
        }
        $out=array();$valid=array();
        foreach ($candidates as $key=>$candidate) {
            if (isset($ambiguous[$key])) { continue; }
            foreach ($candidate['codes'] as $code) {
                if (count($owners[strtolower($code)])!==1) { continue; }
                $out[]=array('hreflang'=>$code,'href'=>$candidate['href']);
                $valid[$key]=$candidate['href'];
            }
        }
        if (!isset($valid[$current])||count($out)<2) { return array(); }
        ksort($valid,SORT_STRING);
        $out[]=array('hreflang'=>'x-default','href'=>$valid[$default]??reset($valid));
        return $out;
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
