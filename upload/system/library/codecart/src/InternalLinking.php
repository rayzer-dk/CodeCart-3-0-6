<?php
namespace CodeCart\Core;

final class InternalLinking {
    private $registry;
    private $db;
    private $config;
    private $url;

    public function __construct($registry) {
        $this->registry = $registry;
        $this->db = $registry->get('db');
        $this->config = $registry->get('config');
        $this->url = $registry->get('url');
    }

    public function enabled(): bool {
        return (bool)(int)$this->config->get('codecart_internal_linking_status');
    }

    public function product(int $productId, int $categoryId = 0, int $manufacturerId = 0, int $limit = 8): array {
        if (!$this->enabled() || $productId < 1) { return array(); }
        $items = array();
        $languageId = (int)$this->config->get('config_language_id');
        $storeId = (int)$this->config->get('config_store_id');
        $limit = max(1, min(12, $limit));

        if ($categoryId < 1) {
            $categoryId = $this->productCategoryId($productId);
        }

        if ($categoryId > 0) {
            $q = $this->safeQuery("SELECT cd.name FROM `" . DB_PREFIX . "category_description` cd JOIN `" . DB_PREFIX . "category_to_store` c2s ON c2s.category_id=cd.category_id WHERE cd.category_id='".(int)$categoryId."' AND cd.language_id='".$languageId."' AND c2s.store_id='".$storeId."' LIMIT 1");
            if ($q && $q->num_rows) { $this->push($items, 'category:' . $categoryId, $q->row['name'], $this->url->link('product/category','path='.(int)$categoryId), 'category'); }
        }
        if ($manufacturerId > 0) {
            $q = $this->safeQuery("SELECT name FROM `" . DB_PREFIX . "manufacturer` WHERE manufacturer_id='".(int)$manufacturerId."' LIMIT 1");
            if ($q && $q->num_rows) { $this->push($items, 'manufacturer:' . $manufacturerId, $q->row['name'], $this->url->link('product/manufacturer/info','manufacturer_id='.(int)$manufacturerId), 'manufacturer'); }
        }
        foreach (array('article_related_product','product_related_article') as $relationTable) {
        if ($this->tableExists($relationTable) && $this->tableExists('article_description') && $this->tableExists('article_to_store')) {
            $q = $this->safeQuery("SELECT a.article_id, ad.name FROM `".DB_PREFIX.$relationTable."` rp JOIN `".DB_PREFIX."article` a ON a.article_id=rp.article_id JOIN `".DB_PREFIX."article_description` ad ON ad.article_id=a.article_id JOIN `".DB_PREFIX."article_to_store` a2s ON a2s.article_id=a.article_id WHERE rp.product_id='".(int)$productId."' AND ad.language_id='".$languageId."' AND a2s.store_id='".$storeId."' AND a.status='1' AND a.date_available<=NOW() ORDER BY a.sort_order ASC,a.article_id DESC LIMIT ".$limit);
            if ($q) { foreach ($q->rows as $row) { $this->push($items, 'article:' . (int)$row['article_id'], $row['name'], $this->url->link('blog/article','article_id='.(int)$row['article_id']), 'article'); } }
        }
        }
        return array_slice(array_values($items), 0, $limit);
    }

    public function category(int $categoryId, int $limit = 8): array {
        if (!$this->enabled() || $categoryId < 1) { return array(); }
        $items = array(); $languageId=(int)$this->config->get('config_language_id'); $storeId=(int)$this->config->get('config_store_id'); $limit=max(1,min(12,$limit));
        $q=$this->safeQuery("SELECT c.category_id,cd.name FROM `".DB_PREFIX."category` c JOIN `".DB_PREFIX."category_description` cd ON cd.category_id=c.category_id JOIN `".DB_PREFIX."category_to_store` c2s ON c2s.category_id=c.category_id WHERE c.parent_id='".(int)$categoryId."' AND c.status='1' AND cd.language_id='".$languageId."' AND c2s.store_id='".$storeId."' ORDER BY c.sort_order ASC,LCASE(cd.name) ASC LIMIT ".$limit);
        if($q){foreach($q->rows as $row){$this->push($items,'category:'.(int)$row['category_id'],$row['name'],$this->url->link('product/category','path='.(int)$categoryId.'_'.(int)$row['category_id']),'category');}}
        if($this->tableExists('article_related_wb')&&$this->tableExists('article_description')&&$this->tableExists('article_to_store')){
            $remaining=max(0,$limit-count($items));
            if($remaining){$q=$this->safeQuery("SELECT a.article_id,ad.name FROM `".DB_PREFIX."article_related_wb` r JOIN `".DB_PREFIX."article` a ON a.article_id=r.article_id JOIN `".DB_PREFIX."article_description` ad ON ad.article_id=a.article_id JOIN `".DB_PREFIX."article_to_store` a2s ON a2s.article_id=a.article_id WHERE r.category_id='".(int)$categoryId."' AND ad.language_id='".$languageId."' AND a2s.store_id='".$storeId."' AND a.status='1' AND a.date_available<=NOW() ORDER BY a.sort_order ASC,a.article_id DESC LIMIT ".$remaining); if($q){foreach($q->rows as $row){$this->push($items,'article:'.(int)$row['article_id'],$row['name'],$this->url->link('blog/article','article_id='.(int)$row['article_id']),'article');}}}
        }
        return array_slice(array_values($items),0,$limit);
    }

    public function article(int $articleId, int $limit = 8): array {
        if(!$this->enabled()||$articleId<1){return array();}
        $items=array();$languageId=(int)$this->config->get('config_language_id');$storeId=(int)$this->config->get('config_store_id');$limit=max(1,min(12,$limit));
        if($this->tableExists('article_related_product')){$q=$this->safeQuery("SELECT p.product_id,pd.name FROM `".DB_PREFIX."article_related_product` r JOIN `".DB_PREFIX."product` p ON p.product_id=r.product_id JOIN `".DB_PREFIX."product_description` pd ON pd.product_id=p.product_id JOIN `".DB_PREFIX."product_to_store` p2s ON p2s.product_id=p.product_id WHERE r.article_id='".(int)$articleId."' AND pd.language_id='".$languageId."' AND p2s.store_id='".$storeId."' AND p.status='1' AND p.date_available<=NOW() ORDER BY p.sort_order ASC,LCASE(pd.name) ASC LIMIT ".$limit);if($q){foreach($q->rows as $row){$this->push($items,'product:'.(int)$row['product_id'],$row['name'],$this->url->link('product/product','product_id='.(int)$row['product_id']),'product');}}}
        if(count($items)<$limit&&$this->tableExists('article_related')){$remaining=$limit-count($items);$q=$this->safeQuery("SELECT a.article_id,ad.name FROM `".DB_PREFIX."article_related` r JOIN `".DB_PREFIX."article` a ON a.article_id=r.related_id JOIN `".DB_PREFIX."article_description` ad ON ad.article_id=a.article_id JOIN `".DB_PREFIX."article_to_store` a2s ON a2s.article_id=a.article_id WHERE r.article_id='".(int)$articleId."' AND ad.language_id='".$languageId."' AND a2s.store_id='".$storeId."' AND a.status='1' AND a.date_available<=NOW() ORDER BY a.sort_order ASC,a.article_id DESC LIMIT ".$remaining);if($q){foreach($q->rows as $row){$this->push($items,'article:'.(int)$row['article_id'],$row['name'],$this->url->link('blog/article','article_id='.(int)$row['article_id']),'article');}}}
        return array_slice(array_values($items),0,$limit);
    }


    /** Preserve editorial selections; only automatic collections opt into this filter. */
    public static function automaticDedupEnabled($registry): bool {
        $config=$registry->get('config');
        return $config && (bool)$config->get('codecart_relation_status') && (bool)$config->get('codecart_relation_storefront_status') && ($config->get('codecart_relation_dedup_status')===null || (bool)$config->get('codecart_relation_dedup_status'));
    }

    public static function candidateLimit($registry,int $limit): int {
        if (!self::automaticDedupEnabled($registry)) { return $limit; }
        return max($limit,min(30,$limit+count((array)$registry->get('codecart_relation_rendered_urls'))+1));
    }

    public static function selectAutomaticCards($registry,array $rows,int $limit,string $kind): array {
        if (!self::automaticDedupEnabled($registry)) { return array_slice($rows,0,$limit); }
        $request=$registry->get('request');
        $get=(array)($request->get??array());
        $url=$registry->get('url');
        if (!$url) { return array_slice($rows,0,$limit); }
        $seen=(array)$registry->get('codecart_relation_rendered_urls');
        $out=array();
        foreach ($rows as $row) {
            if ($kind==='product') {
                $id=(int)($row['product_id']??0);
                if ($id<1 || $id===(int)($get['product_id']??0)) { continue; }
                $href=$url->link('product/product','product_id='.$id);
            } else {
                $id=(int)($row['article_id']??0);
                $news=($row['_source']??'article')==='news';
                if ($id<1 || ($news && $id===(int)($get['news_id']??0)) || (!$news && $id===(int)($get['article_id']??0))) { continue; }
                $href=$url->link($news?'information/uni_news_story':'blog/article',($news?'news_id=':'article_id=').$id);
            }
            $key=self::normalizeHref((string)$href);
            if ($key==='' || isset($seen[$key])) { continue; }
            $seen[$key]=true;
            $out[]=$row;
            if (count($out)>=$limit) { break; }
        }
        return $out;
    }

    public static function rememberCards($registry, array $cards): void {
        $seen=(array)$registry->get('codecart_relation_rendered_urls');
        foreach($cards as $card) {
            $href=self::normalizeHref((string)($card['href']??''));
            if ($href!=='') { $seen[$href]=true; }
        }
        $registry->set('codecart_relation_rendered_urls',$seen);
    }

    public static function excludeRendered($registry,array $links,array $cards=array()): array {
        $seen=(array)$registry->get('codecart_relation_rendered_urls');
        foreach ($cards as $card) {
            $href=self::normalizeHref((string)($card['href']??''));
            if ($href!=='') { $seen[$href]=true; }
        }
        return array_values(array_filter($links,static function($link)use($seen){
            $href=self::normalizeHref((string)($link['href']??''));
            return $href!=='' && !isset($seen[$href]);
        }));
    }

    private static function normalizeHref(string $href): string {
        $href=trim(html_entity_decode($href,ENT_QUOTES,'UTF-8'));
        // Ignore the fragment, but preserve query parameters and language paths.
        return explode('#',$href,2)[0];
    }

    private function productCategoryId(int $productId): int {
        return $this->compat()->getMainCategoryId($productId);
    }

    private function compat(): CompatibilityLayer {
        $compat = $this->registry->get('codecart_compat');
        if (!$compat instanceof CompatibilityLayer) {
            $compat = new CompatibilityLayer($this->registry);
            $this->registry->set('codecart_compat', $compat);
        }
        return $compat;
    }

    private function push(array &$items,string $key,string $title,string $href,string $type): void { $title=trim(strip_tags(html_entity_decode($title,ENT_QUOTES,'UTF-8'))); if($title===''||$href===''){return;} $items[$key]=array('title'=>$title,'href'=>$href,'type'=>$type); }
    // The shared compatibility layer reads the table list once per request.
    private function tableExists(string $table): bool { return $this->compat()->tableExists($table); }
    private function safeQuery(string $sql){try{return $this->db->query($sql);}catch(\Throwable $e){return null;}}
}
