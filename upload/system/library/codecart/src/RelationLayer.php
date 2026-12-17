<?php
namespace CodeCart\Core;

final class RelationLayer {
    private $db;
    private $config;
    private $tableExistsCache = array();
    private $registry;
    private $mixedRevision = '';
    private $mixedKind = '';
    private $articleFulltextAvailable = null;
    private $topicSynonyms = null;
    private $topicSynonymConfig = null;
    private const MIXED_CACHE_SECONDS = 86400;

    public function __construct($registry) {
        $this->registry = $registry;
        $this->db = $registry->get('db');
        $this->config = $registry->get('config');
    }

    public function enabled(): bool {
        return (bool)$this->config->get('codecart_relation_status');
    }

    public function storefrontEnabled(): bool {
        return $this->enabled() && (bool)$this->config->get('codecart_relation_storefront_status');
    }

    public function saveRelation(string $sourceType, int $sourceId, string $targetType, int $targetId, string $relationType = 'related', string $origin = 'module', int $score = 50, string $reason = ''): bool {
        if (!$this->enabled()) { return false; }
        $types = array('product','article','category','manufacturer');
        $origins = array('rule','ai','import','module');
        $sourceType = strtolower(trim($sourceType));
        $targetType = strtolower(trim($targetType));
        $relationType = strtolower(trim($relationType));
        $origin = strtolower(trim($origin));
        if (!in_array($sourceType, $types, true) || !in_array($targetType, $types, true) || !in_array($origin, $origins, true)) { return false; }
        if ($sourceId < 1 || $targetId < 1 || !preg_match('/^[a-z0-9_.:-]{2,32}$/', $relationType)) { return false; }
        if ($sourceType === $targetType && $sourceId === $targetId) { return false; }
        $this->upsertRelation($sourceType, $sourceId, $targetType, $targetId, $relationType, $origin, $score, $reason);
        return true;
    }

    public function getTargetIds(string $sourceType, int $sourceId, string $targetType, string $relationType = 'related', int $limit = 24, ?string $origin = null): array {
        if (!$this->enabled()) { return array(); }
        $types = array('product','article','category','manufacturer');
        $sourceType = strtolower(trim($sourceType));
        $targetType = strtolower(trim($targetType));
        $relationType = strtolower(trim($relationType));
        if (!in_array($sourceType, $types, true) || !in_array($targetType, $types, true) || $sourceId < 1 || !preg_match('/^[a-z0-9_.:-]{2,32}$/', $relationType)) { return array(); }
        $limit = max(1, min(100, $limit));
        $originSql = '';
        if ($origin !== null && $origin !== '') {
            $origin = strtolower(trim($origin));
            if (!in_array($origin, array('rule','ai','import','module'), true)) { return array(); }
            $originSql = " AND origin='" . $this->db->escape($origin) . "'";
        }
        $query = $this->db->query("SELECT target_id FROM `" . DB_PREFIX . "codecart_relation` WHERE source_type='" . $this->db->escape($sourceType) . "' AND source_id='" . (int)$sourceId . "' AND target_type='" . $this->db->escape($targetType) . "' AND relation_type='" . $this->db->escape($relationType) . "' AND status='1'" . $originSql . " ORDER BY score DESC, relation_id ASC LIMIT " . (int)$limit);
        $ids = array();
        foreach ($query->rows as $row) { $ids[] = (int)$row['target_id']; }
        return $ids;
    }

    public function suggestProduct(int $productId, ?int $productLimit = null, ?int $articleLimit = null): array {
        if (!$this->enabled()) { return array('products' => array(), 'articles' => array()); }
        $productId = max(0, $productId);
        if ($productId < 1) {
            return array('products' => array(), 'articles' => array());
        }

        $productLimit = $productLimit === null ? $this->intSetting('codecart_relation_product_limit', 8, 1, 24) : max(1, min(24, $productLimit));
        $articleLimit = $articleLimit === null ? $this->intSetting('codecart_relation_article_limit', 3, 0, 12) : max(0, min(12, $articleLimit));
        $source = $this->getProductSource($productId);
        if (!$source) {
            return array('products' => array(), 'articles' => array());
        }

        $products = $this->excludeManualProductTargets($productId, 'product', $this->suggestProductsForSource($source, $productLimit * 2));
        $articles = $articleLimit > 0 ? $this->excludeManualProductTargets($productId, 'article', $this->suggestArticlesForSource($source, $articleLimit * 3)) : array();
        return array(
            'products' => array_slice($products, 0, $productLimit),
            'articles' => array_slice($articles, 0, $articleLimit)
        );
    }

    public function suggestCategory(int $categoryId, ?int $productLimit = null, ?int $articleLimit = null): array {
        if (!$this->enabled() || $categoryId < 1) {
            return array('products' => array(), 'articles' => array());
        }
        $productLimit = $productLimit === null ? $this->intSetting('codecart_relation_product_limit', 8, 1, 24) : max(1, min(24, $productLimit));
        $articleLimit = $articleLimit === null ? $this->intSetting('codecart_relation_article_limit', 3, 0, 12) : max(0, min(12, $articleLimit));
        $languageId = (int)$this->config->get('config_language_id');
        $sourceQuery = $this->db->query("SELECT c.category_id, cd.name, cd.meta_keyword FROM `" . DB_PREFIX . "category` c INNER JOIN `" . DB_PREFIX . "category_description` cd ON (cd.category_id=c.category_id AND cd.language_id='" . $languageId . "') WHERE c.category_id='" . (int)$categoryId . "' LIMIT 1");
        if (!$sourceQuery->num_rows) { return array('products'=>array(),'articles'=>array()); }
        $tokens = $this->tokens((string)$sourceQuery->row['name'] . ' ' . (string)$sourceQuery->row['meta_keyword']);

        $branch = $this->branchCategories(array($categoryId));
        $products = array();
        if ($branch) {
            $stockSql = $this->boolSetting('codecart_relation_in_stock_only', true) ? " AND p.quantity > 0" : '';
            $query = $this->db->query("SELECT p.product_id, p.quantity, p.sort_order, pd.name, MAX(p2c.category_id='" . (int)$categoryId . "') AS direct_category FROM `" . DB_PREFIX . "product_to_category` p2c INNER JOIN `" . DB_PREFIX . "product` p ON (p.product_id=p2c.product_id) INNER JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id=p.product_id AND pd.language_id='" . $languageId . "') WHERE p2c.category_id IN (" . implode(',', array_map('intval',$branch)) . ") AND p.status='1' AND p.date_available <= NOW()" . $stockSql . " GROUP BY p.product_id,p.quantity,p.sort_order,pd.name ORDER BY direct_category DESC,p.quantity DESC,p.sort_order ASC,p.product_id ASC LIMIT 120");
            foreach ($query->rows as $row) {
                $score = !empty($row['direct_category']) ? 90 : 72;
                $overlap = $this->tokenOverlap($tokens, $this->tokens((string)$row['name']));
                if ($overlap > 0) { $score += min(8, $overlap * 2); }
                if ((int)$row['quantity'] > 0) { $score += 2; }
                $products[] = array('id'=>(int)$row['product_id'],'name'=>(string)$row['name'],'score'=>min(100,$score),'reason'=>(!empty($row['direct_category'])?'same_category':'subcategory') . ($overlap ? ',name:' . $overlap : ''));
            }
        }
        $products = $this->excludeManualCategoryTargets($categoryId, 'product', $products);
        $products = array_slice($products, 0, $productLimit);

        $articles = $articleLimit > 0 ? $this->suggestArticlesByTokens($tokens, $articleLimit * 3) : array();
        $articles = $this->excludeManualCategoryTargets($categoryId, 'article', $articles);
        $articles = array_slice($articles, 0, $articleLimit);
        return array('products'=>$products,'articles'=>$articles);
    }

    public function suggestArticle(int $articleId, ?int $productLimit = null, ?int $articleLimit = null): array {
        if (!$this->enabled() || $articleId < 1 || !$this->tableExists('article')) {
            return array('products' => array(), 'articles' => array());
        }
        $productLimit = $productLimit === null ? $this->intSetting('codecart_relation_product_limit', 8, 1, 24) : max(1, min(24, $productLimit));
        $articleLimit = $articleLimit === null ? $this->intSetting('codecart_relation_article_limit', 3, 0, 12) : max(0, min(12, $articleLimit));
        $languageId = (int)$this->config->get('config_language_id');
        $sourceQuery = $this->db->query("SELECT a.article_id, ad.name, ad.tag, ad.meta_keyword FROM `" . DB_PREFIX . "article` a INNER JOIN `" . DB_PREFIX . "article_description` ad ON (ad.article_id=a.article_id AND ad.language_id='" . $languageId . "') WHERE a.article_id='" . (int)$articleId . "' LIMIT 1");
        if (!$sourceQuery->num_rows) { return array('products'=>array(),'articles'=>array()); }
        $tokens = $this->tokens((string)$sourceQuery->row['name'] . ' ' . (string)$sourceQuery->row['tag'] . ' ' . (string)$sourceQuery->row['meta_keyword']);

        $blogCategoryIds = array();
        if ($this->tableExists('article_to_blog_category')) {
            $cq = $this->db->query("SELECT blog_category_id FROM `" . DB_PREFIX . "article_to_blog_category` WHERE article_id='" . (int)$articleId . "'");
            foreach ($cq->rows as $r) { $blogCategoryIds[]=(int)$r['blog_category_id']; }
        }

        $articles = array();
        $conditions = array();
        if ($blogCategoryIds) { $conditions[] = "a2c.blog_category_id IN (" . implode(',',array_map('intval',$blogCategoryIds)) . ")"; }
        $likes = $this->articleTokenConditions($tokens, 'ad');
        if ($likes) { $conditions[] = '(' . implode(' OR ', $likes) . ')'; }
        if ($conditions) {
            $join = $blogCategoryIds ? " LEFT JOIN `" . DB_PREFIX . "article_to_blog_category` a2c ON (a2c.article_id=a.article_id)" : '';
            $query = $this->db->query("SELECT a.article_id, ad.name, ad.tag, ad.meta_keyword, " . ($blogCategoryIds ? "MAX(a2c.blog_category_id IN (" . implode(',',array_map('intval',$blogCategoryIds)) . "))" : "0") . " AS same_blog_category FROM `" . DB_PREFIX . "article` a INNER JOIN `" . DB_PREFIX . "article_description` ad ON (ad.article_id=a.article_id AND ad.language_id='" . $languageId . "')" . $join . " WHERE a.article_id <> '" . (int)$articleId . "' AND a.status='1' AND a.date_available <= NOW() AND (" . implode(' OR ',$conditions) . ") GROUP BY a.article_id,ad.name,ad.tag,ad.meta_keyword ORDER BY same_blog_category DESC,a.viewed DESC,a.sort_order ASC,a.article_id ASC LIMIT 100");
            foreach ($query->rows as $row) {
                $overlap=$this->tokenOverlap($tokens,$this->tokens((string)$row['name'].' '.(string)$row['tag'].' '.(string)$row['meta_keyword']));
                $score=!empty($row['same_blog_category'])?70:35;
                if ($overlap>0) { $score+=min(30,$overlap*10); }
                if ($score<40) { continue; }
                $reason=array(); if(!empty($row['same_blog_category']))$reason[]='same_blog_category'; if($overlap)$reason[]='text:'.$overlap;
                $articles[]=array('id'=>(int)$row['article_id'],'name'=>(string)$row['name'],'score'=>min(100,$score),'reason'=>implode(',',$reason));
            }
        }
        $articles=$this->excludeManualArticleTargets($articleId,'article',$articles);
        $articles=array_slice($articles,0,$articleLimit);

        $products=$this->suggestProductsByTokens($tokens,$productLimit*3);
        $products=$this->excludeManualArticleTargets($articleId,'product',$products);
        $products=array_slice($products,0,$productLimit);
        return array('products'=>$products,'articles'=>$articles);
    }

    public function generateProduct(int $productId): array {
        if (!$this->enabled()) {
            return array('status' => 'disabled', 'product_id' => $productId, 'products' => 0, 'articles' => 0);
        }

        $suggestions = $this->suggestProduct($productId);
        $products = 0;
        $articles = 0;

        $this->db->beginTransaction();
        try {
            $this->db->query("DELETE FROM `" . DB_PREFIX . "codecart_relation` WHERE source_type='product' AND source_id='" . (int)$productId . "' AND origin='rule'");
            foreach ($suggestions['products'] as $row) {
                $this->upsertRelation('product', $productId, 'product', (int)$row['id'], 'related', 'rule', (int)$row['score'], (string)$row['reason']);
                $products++;
            }
            foreach ($suggestions['articles'] as $row) {
                $this->upsertRelation('product', $productId, 'article', (int)$row['id'], 'related', 'rule', (int)$row['score'], (string)$row['reason']);
                $articles++;
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            try { $this->db->rollback(); } catch (\Throwable $ignored) {}
            throw $e;
        }

        return array('status' => 'ok', 'product_id' => $productId, 'products' => $products, 'articles' => $articles);
    }


    /**
     * Storefront analogues are selected lazily, scoped to the current
     * store/language, and cached daily. The administrative batch remains
     * available, but a newly created product does not depend on its execution.
     */
    public function recommendedAnalogIds(int $productId,int $limit=8,bool $preview=false): array {
        return array_column($this->recommendedAnalogRows($productId,$limit,$preview),'id');
    }

    private function recommendedAnalogRows(int $productId,int $limit,bool $preview): array {
        if (!($preview?$this->enabled():$this->storefrontEnabled()) || $productId<1 || $limit<1) { return array(); }
        $limit=min(24,$limit);
        $language=(int)$this->config->get('config_language_id');
        $store=(int)$this->config->get('config_store_id');
        $key=$preview?'':$this->mixedCacheKey('analogs','product',$productId,$limit,'');
        $cached=$this->readMixedCache($key);
        if ($cached!==null && $this->visibleCachedProducts($cached,$language,$store)) { return $cached; }
        $source=$this->getProductSource($productId);
        if (!$source) { return array(); }
        $rows=$this->excludeManualProductTargets($productId,'product',$this->suggestProductsForSource($source,min(120,$limit*3)));
        // A confirmed accessory is not an automatically inferred substitute.
        $accessories=$this->compatibleAccessoryIds($productId,24);
        $result=array();
        foreach ($rows as $row) {
            if (in_array((int)$row['id'],$accessories,true)) { continue; }
            $result[]=array('id'=>(int)$row['id'],'name'=>$row['name'],'score'=>$row['score'],'reason'=>$row['reason'],'manual'=>false);
            if (count($result)>=$limit) { break; }
        }
        $this->writeMixedCache($key,$result);
        return $result;
    }

    public function getAutoProductIds(int $productId, int $limit = 12): array {
        if (!$this->storefrontEnabled() || $productId < 1) {
            return array();
        }
        $limit = max(1, min(48, $limit));
        $visibility=$this->boolSetting('codecart_relation_in_stock_only',true)?" AND p.quantity>0":"";
        if ($this->config->get('config_noindex_status')) { $visibility.=" AND p.noindex>0"; }
        $query = $this->db->query("SELECT cr.target_id FROM `" . DB_PREFIX . "codecart_relation` cr INNER JOIN `" . DB_PREFIX . "product_to_store` p2s ON (p2s.product_id=cr.target_id AND p2s.store_id='" . (int)$this->config->get('config_store_id') . "') JOIN `" . DB_PREFIX . "product` p ON p.product_id=cr.target_id AND p.status=1 AND p.date_available<=NOW() WHERE cr.source_type='product' AND cr.source_id='" . (int)$productId . "' AND cr.target_type='product' AND cr.relation_type='related' AND cr.origin='rule' AND cr.status='1'" . $visibility . " ORDER BY cr.score DESC, cr.relation_id ASC LIMIT " . (int)$limit);
        $ids = array();
        foreach ($query->rows as $row) {
            $ids[] = (int)$row['target_id'];
        }
        return $ids;
    }

    public function getAutoArticleIds(int $productId, int $limit = 6): array {
        if (!$this->storefrontEnabled() || $productId < 1) {
            return array();
        }
        $limit = max(1, min(24, $limit));
        $query = $this->db->query("SELECT cr.target_id FROM `" . DB_PREFIX . "codecart_relation` cr INNER JOIN `" . DB_PREFIX . "article_to_store` a2s ON (a2s.article_id=cr.target_id AND a2s.store_id='" . (int)$this->config->get('config_store_id') . "') WHERE cr.source_type='product' AND cr.source_id='" . (int)$productId . "' AND cr.target_type='article' AND cr.relation_type='related' AND cr.origin='rule' AND cr.status='1' ORDER BY cr.score DESC, cr.relation_id ASC LIMIT " . (int)$limit);
        $ids = array();
        foreach ($query->rows as $row) {
            $ids[] = (int)$row['target_id'];
        }
        return $ids;
    }

    public function stats(): array {
        $stats = array('total' => 0, 'products' => 0, 'articles' => 0, 'sources' => 0);
        try {
            $query = $this->db->query("SELECT COUNT(*) AS total, COUNT(DISTINCT CONCAT(source_type, ':', source_id)) AS sources, SUM(target_type='product') AS products, SUM(target_type='article') AS articles FROM `" . DB_PREFIX . "codecart_relation` WHERE origin='rule' AND status='1'");
            if ($query->num_rows) {
                $stats['total'] = (int)$query->row['total'];
                $stats['sources'] = (int)$query->row['sources'];
                $stats['products'] = (int)$query->row['products'];
                $stats['articles'] = (int)$query->row['articles'];
            }
        } catch (\Throwable $e) {
            // Migration/preflight can render the settings page before the table is created.
        }
        return $stats;
    }

    public function getRelations(array $filter = array()): array {
        if (!$this->tableExists('codecart_relation')) { return array(); }
        $languageId = (int)$this->config->get('config_language_id');
        $start = max(0, isset($filter['start']) ? (int)$filter['start'] : 0);
        $limit = max(1, min(100, isset($filter['limit']) ? (int)$filter['limit'] : 25));
        $sortMap = array(
            'source' => 'source_name',
            'target' => 'target_name',
            'type' => 'cr.target_type',
            'score' => 'cr.score',
            'status' => 'cr.status',
            'date_modified' => 'cr.date_modified'
        );
        $sort = isset($filter['sort']) && isset($sortMap[$filter['sort']]) ? $sortMap[$filter['sort']] : 'cr.score';
        $order = isset($filter['order']) && strtoupper((string)$filter['order']) === 'ASC' ? 'ASC' : 'DESC';
        $where = $this->relationWhere($filter);
        $nameSource = "COALESCE(spd.name,sad.name,scd.name,sm.name,CONCAT(cr.source_type,' #',cr.source_id))";
        $nameTarget = "COALESCE(tpd.name,tad.name,tcd.name,tm.name,CONCAT(cr.target_type,' #',cr.target_id))";
        $joins = $this->relationNameJoins($languageId);
        $sql = "SELECT cr.*, " . $nameSource . " AS source_name, " . $nameTarget . " AS target_name FROM `" . DB_PREFIX . "codecart_relation` cr " . $joins . " WHERE " . $where . " ORDER BY " . $sort . " " . $order . ", cr.relation_id DESC LIMIT " . $start . "," . $limit;
        $query = $this->db->query($sql);
        return $query->rows;
    }

    public function getRelationTotal(array $filter = array()): int {
        if (!$this->tableExists('codecart_relation')) { return 0; }
        $languageId = (int)$this->config->get('config_language_id');
        $joins = $this->relationNameJoins($languageId);
        $where = $this->relationWhere($filter);
        $query = $this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "codecart_relation` cr " . $joins . " WHERE " . $where);
        return $query->num_rows ? (int)$query->row['total'] : 0;
    }

    public function setRelationStatus(array $relationIds, int $status): int {
        if (!$this->tableExists('codecart_relation')) { return 0; }
        $ids = array_values(array_unique(array_filter(array_map('intval', $relationIds))));
        $ids = array_slice($ids, 0, 1000);
        if (!$ids) { return 0; }
        $this->db->query("UPDATE `" . DB_PREFIX . "codecart_relation` SET status='" . ($status ? 1 : 0) . "', date_modified=NOW() WHERE origin='rule' AND relation_id IN (" . implode(',', $ids) . ")");
        return (int)$this->db->countAffected();
    }

    public function deleteRelations(array $relationIds): int {
        if (!$this->tableExists('codecart_relation')) { return 0; }
        $ids = array_values(array_unique(array_filter(array_map('intval', $relationIds))));
        $ids = array_slice($ids, 0, 1000);
        if (!$ids) { return 0; }
        $this->db->query("DELETE FROM `" . DB_PREFIX . "codecart_relation` WHERE origin='rule' AND relation_id IN (" . implode(',', $ids) . ")");
        return (int)$this->db->countAffected();
    }

    private function relationNameJoins(int $languageId): string {
        return " LEFT JOIN `" . DB_PREFIX . "product_description` spd ON (cr.source_type='product' AND spd.product_id=cr.source_id AND spd.language_id='" . $languageId . "')"
            . " LEFT JOIN `" . DB_PREFIX . "article_description` sad ON (cr.source_type='article' AND sad.article_id=cr.source_id AND sad.language_id='" . $languageId . "')"
            . " LEFT JOIN `" . DB_PREFIX . "category_description` scd ON (cr.source_type='category' AND scd.category_id=cr.source_id AND scd.language_id='" . $languageId . "')"
            . " LEFT JOIN `" . DB_PREFIX . "manufacturer` sm ON (cr.source_type='manufacturer' AND sm.manufacturer_id=cr.source_id)"
            . " LEFT JOIN `" . DB_PREFIX . "product_description` tpd ON (cr.target_type='product' AND tpd.product_id=cr.target_id AND tpd.language_id='" . $languageId . "')"
            . " LEFT JOIN `" . DB_PREFIX . "article_description` tad ON (cr.target_type='article' AND tad.article_id=cr.target_id AND tad.language_id='" . $languageId . "')"
            . " LEFT JOIN `" . DB_PREFIX . "category_description` tcd ON (cr.target_type='category' AND tcd.category_id=cr.target_id AND tcd.language_id='" . $languageId . "')"
            . " LEFT JOIN `" . DB_PREFIX . "manufacturer` tm ON (cr.target_type='manufacturer' AND tm.manufacturer_id=cr.target_id)";
    }

    private function relationWhere(array $filter): string {
        $where = array("cr.origin='rule'");
        if (!empty($filter['target_type']) && in_array($filter['target_type'], array('product','article','category','manufacturer'), true)) {
            $where[] = "cr.target_type='" . $this->db->escape($filter['target_type']) . "'";
        }
        if (isset($filter['status']) && $filter['status'] !== '' && in_array((string)$filter['status'], array('0','1'), true)) {
            $where[] = "cr.status='" . (int)$filter['status'] . "'";
        }
        if (!empty($filter['search'])) {
            $needle = $this->db->escape((string)$filter['search']);
            $where[] = "(spd.name LIKE '%" . $needle . "%' OR sad.name LIKE '%" . $needle . "%' OR scd.name LIKE '%" . $needle . "%' OR sm.name LIKE '%" . $needle . "%' OR tpd.name LIKE '%" . $needle . "%' OR tad.name LIKE '%" . $needle . "%' OR tcd.name LIKE '%" . $needle . "%' OR tm.name LIKE '%" . $needle . "%' OR cr.reason LIKE '%" . $needle . "%' OR cr.source_id='" . (int)$filter['search'] . "' OR cr.target_id='" . (int)$filter['search'] . "')";
        }
        return implode(' AND ', $where);
    }

    public function purgeEntity(string $type, int $id): int {
        if (!$this->enabled()) { return 0; }
        $type = strtolower(trim($type));
        if ($id < 1 || !in_array($type, array('product','article','category','manufacturer'), true) || !$this->tableExists('codecart_relation')) { return 0; }
        $this->db->query("DELETE FROM `" . DB_PREFIX . "codecart_relation` WHERE (source_type='" . $this->db->escape($type) . "' AND source_id='" . (int)$id . "') OR (target_type='" . $this->db->escape($type) . "' AND target_id='" . (int)$id . "')");
        return (int)$this->db->countAffected();
    }

    public function invalidateProductRulesByCategory(int $categoryId): int {
        if (!$this->enabled()) { return 0; }
        if ($categoryId < 1 || !$this->tableExists('codecart_relation') || !$this->tableExists('product_to_category')) { return 0; }
        $this->db->query("DELETE cr FROM `" . DB_PREFIX . "codecart_relation` cr INNER JOIN `" . DB_PREFIX . "product_to_category` p2c ON (p2c.product_id=cr.source_id) WHERE cr.source_type='product' AND cr.origin='rule' AND p2c.category_id='" . (int)$categoryId . "'");
        return (int)$this->db->countAffected();
    }

    public function invalidateProductRulesByManufacturer(int $manufacturerId): int {
        if (!$this->enabled()) { return 0; }
        if ($manufacturerId < 1 || !$this->tableExists('codecart_relation') || !$this->tableExists('product')) { return 0; }
        $this->db->query("DELETE cr FROM `" . DB_PREFIX . "codecart_relation` cr INNER JOIN `" . DB_PREFIX . "product` p ON (p.product_id=cr.source_id) WHERE cr.source_type='product' AND cr.origin='rule' AND p.manufacturer_id='" . (int)$manufacturerId . "'");
        return (int)$this->db->countAffected();
    }

    public function cleanupOrphans(): int {
        if (!$this->enabled() || !$this->tableExists('codecart_relation')) { return 0; }
        $map = array(
            'product' => array('product', 'product_id'),
            'category' => array('category', 'category_id'),
            'manufacturer' => array('manufacturer', 'manufacturer_id'),
            'article' => array('article', 'article_id')
        );
        $removed = 0;
        foreach ($map as $type => $definition) {
            [$table, $idColumn] = $definition;
            if (!$this->tableExists($table)) { continue; }
            foreach (array('source' => 'source_id', 'target' => 'target_id') as $side => $relationIdColumn) {
                $typeColumn = $side . '_type';
                $alias = $side === 'source' ? 'src' : 'dst';
                $this->db->query("DELETE cr FROM `" . DB_PREFIX . "codecart_relation` cr LEFT JOIN `" . DB_PREFIX . $table . "` " . $alias . " ON (" . $alias . ".`" . $idColumn . "`=cr.`" . $relationIdColumn . "`) WHERE cr.`" . $typeColumn . "`='" . $this->db->escape($type) . "' AND " . $alias . ".`" . $idColumn . "` IS NULL");
                $removed += (int)$this->db->countAffected();
            }
        }
        return $removed;
    }

    public function clearAuto(bool $force = false): int {
        if (!$force && !$this->enabled()) { return 0; }
        $this->db->query("DELETE FROM `" . DB_PREFIX . "codecart_relation` WHERE origin='rule'");
        return (int)$this->db->countAffected();
    }

    private function getProductSource(int $productId): array {
        $languageId = (int)$this->config->get('config_language_id');
        $query = $this->db->query("SELECT p.product_id, p.manufacturer_id, p.quantity, p.model, p.sku, p.mpn, pd.name FROM `" . DB_PREFIX . "product` p INNER JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id=p.product_id AND pd.language_id='" . $languageId . "') WHERE p.product_id='" . (int)$productId . "' AND p.status=1 AND p.date_available<=NOW() AND EXISTS (SELECT 1 FROM `" . DB_PREFIX . "product_to_store` ps WHERE ps.product_id=p.product_id AND ps.store_id=" . (int)$this->config->get('config_store_id') . ") LIMIT 1");
        if (!$query->num_rows) {
            return array();
        }

        $source = $query->row;
        $source['categories'] = array();
        $categoryQuery = $this->db->query("SELECT category_id FROM `" . DB_PREFIX . "product_to_category` WHERE product_id='" . (int)$productId . "'");
        foreach ($categoryQuery->rows as $row) {
            $source['categories'][] = (int)$row['category_id'];
        }
        $source['categories'] = array_values(array_unique(array_filter($source['categories'])));

        $source['attributes'] = array();
        $attributeQuery = $this->db->query("SELECT DISTINCT attribute_id FROM `" . DB_PREFIX . "product_attribute` WHERE product_id='" . (int)$productId . "' AND language_id='" . $languageId . "'");
        foreach ($attributeQuery->rows as $row) {
            $source['attributes'][] = (int)$row['attribute_id'];
        }
        $source['attributes'] = array_values(array_unique(array_filter($source['attributes'])));
        $source['tokens'] = $this->tokens((string)$source['name'] . ' ' . (string)$source['model']);
        $source['codes']=$this->catalogCodes((string)$source['model'].' '.(string)$source['sku'].' '.(string)$source['mpn']);
        return $source;
    }

    private function suggestProductsForSource(array $source, int $limit): array {
        $directCategories = $source['categories'];
        $branchCategories = $this->branchCategories($directCategories);
        $manufacturerId = (int)$source['manufacturer_id'];
        $conditions = array();
        if ($branchCategories) {
            // Category/subcategory is the primary candidate pool. Manufacturer is
            // used as a ranking signal, not as a broad OR that could scan a very
            // large brand catalog on 100k+ product stores.
            $conditions[] = "p2c.category_id IN (" . implode(',', array_map('intval', $branchCategories)) . ")";
        } elseif ($this->boolSetting('codecart_relation_use_manufacturer', true) && $manufacturerId > 0) {
            $conditions[] = "p.manufacturer_id='" . $manufacturerId . "'";
        }
        if (!$conditions) {
            return $this->fallbackProductNameSuggestions($source, $limit);
        }

        $languageId = (int)$this->config->get('config_language_id');
        $directSql = $directCategories ? implode(',', array_map('intval', $directCategories)) : '0';
        $branchSql = $branchCategories ? implode(',', array_map('intval', $branchCategories)) : '0';
        $stockSql = $this->boolSetting('codecart_relation_in_stock_only', true) ? " AND p.quantity > 0" : '';
        $stockSql .= " AND EXISTS (SELECT 1 FROM `" . DB_PREFIX . "product_to_store` ps WHERE ps.product_id=p.product_id AND ps.store_id=" . (int)$this->config->get('config_store_id') . ")";
        if ($this->config->get('config_noindex_status')) { $stockSql .= " AND p.noindex>0"; }

        $nameMatches=array();
        foreach (array_slice($this->topicTokens((string)$source['name'].' '.(string)$source['model']),0,8) as $term) {
            $escaped=$this->db->escape($term);
            $nameMatches[]="(pd.name LIKE '%".$escaped."%' OR p.model LIKE '%".$escaped."%')";
        }
        $candidateOrder=$nameMatches?'('.implode(' + ',$nameMatches).') DESC, ':'';
        $manufacturerOrder=$this->boolSetting('codecart_relation_use_manufacturer',true) && $manufacturerId>0 ? "(p.manufacturer_id='".$manufacturerId."') DESC, " : '';
        $sql = "SELECT p.product_id, p.manufacturer_id, p.quantity, p.sort_order, pd.name, p.model, p.sku, p.mpn, " .
            "MAX(CASE WHEN p2c.category_id IN (" . $directSql . ") THEN 1 ELSE 0 END) AS direct_category, " .
            "MAX(CASE WHEN p2c.category_id IN (" . $branchSql . ") THEN 1 ELSE 0 END) AS branch_category " .
            "FROM `" . DB_PREFIX . "product` p " .
            "INNER JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id=p.product_id AND pd.language_id='" . $languageId . "') " .
            "LEFT JOIN `" . DB_PREFIX . "product_to_category` p2c ON (p2c.product_id=p.product_id) " .
            "WHERE p.product_id <> '" . (int)$source['product_id'] . "' AND p.status='1' AND p.date_available <= NOW()" . $stockSql . " AND (" . implode(' OR ', $conditions) . ") " .
            "GROUP BY p.product_id, p.manufacturer_id, p.quantity, p.sort_order, pd.name, p.model, p.sku, p.mpn " .
            "ORDER BY ".$candidateOrder."direct_category DESC, branch_category DESC, ".$manufacturerOrder."p.quantity DESC, p.sort_order ASC, p.product_id ASC LIMIT 120";

        $query = $this->db->query($sql);
        if (!$query->num_rows) {
            return $this->fallbackProductNameSuggestions($source, $limit);
        }

        $candidateIds = array();
        foreach ($query->rows as $row) {
            $candidateIds[] = (int)$row['product_id'];
        }
        $sharedAttributes = $this->sharedAttributeCounts($candidateIds, $source['attributes'], (int)$source['product_id']);
        $weights=$this->productWeights();
        $rows = array();
        foreach ($query->rows as $row) {
            $id = (int)$row['product_id'];
            $score = 0;
            $reasons = array();
            if (!empty($row['direct_category'])) {
                $score += $weights['category'];
                $reasons[] = 'same_category';
            } elseif (!empty($row['branch_category'])) {
                $score += (int)round($weights['category']*2/3);
                $reasons[] = 'subcategory';
            }
            if ($this->boolSetting('codecart_relation_use_manufacturer', true) && $manufacturerId > 0 && (int)$row['manufacturer_id'] === $manufacturerId) {
                $score += $weights['manufacturer'];
                $reasons[] = 'manufacturer';
            }
            $shared = isset($sharedAttributes[$id]) ? (int)$sharedAttributes[$id] : 0;
            if ($shared > 0) {
                $score += min($weights['attributes'], (int)round($shared*$weights['attributes']/6));
                $reasons[] = 'attributes:' . $shared;
            }
            $candidateTokens = $this->topicTokens((string)$row['name'].' '.(string)$row['model']);
            $sourceTokens = $this->topicTokens((string)$source['name'].' '.(string)$source['model']);
            $overlap = count($this->topicMatches($sourceTokens, $candidateTokens));
            $matchingCode=(bool)array_intersect($source['codes']??array(),$this->catalogCodes((string)$row['model'].' '.(string)$row['sku'].' '.(string)$row['mpn']));
            if ($matchingCode) { $score+=$weights['code']; $reasons[]='catalog_code'; }
            // Category and brand alone do not prove that two products are substitutes.
            $distinctive = count($sourceTokens)===1 && $overlap===1 && mb_strlen($sourceTokens[0],'UTF-8')>=8;
            $mode=$this->relevanceMode();
            $evidence=($overlap>=2 || $shared>=2 || ($overlap===1 && $shared>=1) || $distinctive);
            if ($mode==='strict') { $evidence=($overlap>=2 && $shared>=1) || $overlap>=3 || $shared>=3 || ($distinctive && $shared>=1); }
            if ($mode==='extended' && !empty($row['direct_category'])) {
                foreach (array_intersect($sourceTokens,$candidateTokens) as $term) {
                    if (mb_strlen($term,'UTF-8')>=10 && preg_match('/\p{L}/u',$term)) { $evidence=true; break; }
                }
            }
            if ($matchingCode && (!empty($row['direct_category']) || $overlap>0 || $shared>0)) { $evidence=true; }
            if (!$evidence) { continue; }
            if ($overlap > 0) {
                $score += min($weights['name'], (int)round($overlap*$weights['name']/3));
                $reasons[] = 'name:' . $overlap;
            }
            if ((int)$row['quantity'] > 0) {
                $score += $weights['stock'];
            }
            if ($score < $this->intSetting('codecart_relation_min_score',45,35,90)) {
                continue;
            }
            $score = min(100, $score);
            $rows[] = array('id' => $id, 'name' => (string)$row['name'], 'score' => $score, 'reason' => implode(',', $reasons));
        }
        usort($rows, static function($a, $b) {
            if ((int)$a['score'] === (int)$b['score']) { return (int)$a['id'] <=> (int)$b['id']; }
            return (int)$b['score'] <=> (int)$a['score'];
        });
        return array_slice($rows, 0, $limit);
    }

    private function fallbackProductNameSuggestions(array $source, int $limit): array {
        $tokens = $source['tokens'];
        if (!$tokens) { return array(); }
        $languageId = (int)$this->config->get('config_language_id');
        $likes = array();
        foreach (array_slice($tokens, 0, 4) as $token) {
            $likes[] = "pd.name LIKE '%" . $this->db->escape($token) . "%'";
        }
        if (!$likes) { return array(); }
        $stockSql = $this->boolSetting('codecart_relation_in_stock_only', true) ? " AND p.quantity > 0" : '';
        $stockSql .= " AND EXISTS (SELECT 1 FROM `" . DB_PREFIX . "product_to_store` ps WHERE ps.product_id=p.product_id AND ps.store_id=" . (int)$this->config->get('config_store_id') . ")";
        if ($this->config->get('config_noindex_status')) { $stockSql .= " AND p.noindex>0"; }
        $query = $this->db->query("SELECT p.product_id, pd.name, p.quantity FROM `" . DB_PREFIX . "product` p INNER JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id=p.product_id AND pd.language_id='" . $languageId . "') WHERE p.product_id <> '" . (int)$source['product_id'] . "' AND p.status='1' AND p.date_available <= NOW()" . $stockSql . " AND (" . implode(' OR ', $likes) . ") ORDER BY p.sort_order ASC, p.product_id ASC LIMIT 80");
        $rows = array();
        foreach ($query->rows as $row) {
            $overlap = $this->tokenOverlap($tokens, $this->tokens((string)$row['name']));
            if ($overlap < 2) { continue; }
            $score=min(65,35+$overlap*8);
            if (($this->relevanceMode()==='strict' && $overlap<3) || $score<$this->intSetting('codecart_relation_min_score',45,35,90)) { continue; }
            $rows[] = array('id'=>(int)$row['product_id'], 'name'=>(string)$row['name'], 'score'=>$score, 'reason'=>'name:' . $overlap);
        }
        usort($rows, static function($a,$b){ return (int)$b['score'] <=> (int)$a['score']; });
        return array_slice($rows, 0, $limit);
    }

    private function suggestArticlesForSource(array $source, int $limit): array {
        if (!$this->tableExists('article') || !$this->tableExists('article_description')) { return array(); }
        $limit=max(1,min(100,$limit));
        $languageId=(int)$this->config->get('config_language_id');
        $rows=array();

        // Existing category/manufacturer editorial relations are the strongest signal.
        // Product categories are considered first; articles attached to their parent
        // categories are inherited with a slightly lower score.
        if (!empty($source['categories']) && $this->tableExists('article_related_wb')) {
            $directCategoryIds=array_values(array_unique(array_filter(array_map('intval',$source['categories']))));
            $categoryScores=array();
            foreach($directCategoryIds as $categoryId){$categoryScores[$categoryId]=95;}
            if($directCategoryIds && $this->tableExists('category_path')){
                $pq=$this->db->query("SELECT DISTINCT path_id FROM `".DB_PREFIX."category_path` WHERE category_id IN (".implode(',',$directCategoryIds).")");
                foreach($pq->rows as $pr){$parentId=(int)$pr['path_id'];if($parentId>0&&!isset($categoryScores[$parentId])){$categoryScores[$parentId]=88;}}
            }
            if($categoryScores){
                $categoryIds=array_keys($categoryScores);
                $q=$this->db->query("SELECT DISTINCT ar.category_id,a.article_id,ad.name FROM `".DB_PREFIX."article_related_wb` ar INNER JOIN `".DB_PREFIX."article` a ON (a.article_id=ar.article_id) INNER JOIN `".DB_PREFIX."article_description` ad ON (ad.article_id=a.article_id AND ad.language_id='".$languageId."') WHERE ar.category_id IN (".implode(',',array_map('intval',$categoryIds)).") AND a.status='1' AND a.date_available<=NOW() ORDER BY a.sort_order ASC,a.article_id ASC LIMIT 80");
                foreach($q->rows as $r){
                    $id=(int)$r['article_id'];$categoryId=(int)$r['category_id'];$score=isset($categoryScores[$categoryId])?(int)$categoryScores[$categoryId]:88;$reason=$score>=95?'same_category':'parent_category';
                    if(!isset($rows[$id])||$score>(int)$rows[$id]['score']){$rows[$id]=array('id'=>$id,'name'=>(string)$r['name'],'score'=>$score,'reason'=>$reason);}
                }
            }
        }
        $manufacturerId=(int)($source['manufacturer_id']??0);
        if($manufacturerId>0 && $this->tableExists('article_related_mn')){
            $q=$this->db->query("SELECT DISTINCT a.article_id,ad.name FROM `".DB_PREFIX."article_related_mn` ar INNER JOIN `".DB_PREFIX."article` a ON (a.article_id=ar.article_id) INNER JOIN `".DB_PREFIX."article_description` ad ON (ad.article_id=a.article_id AND ad.language_id='".$languageId."') WHERE ar.manufacturer_id='".$manufacturerId."' AND a.status='1' AND a.date_available<=NOW() ORDER BY a.sort_order ASC,a.article_id ASC LIMIT 40");
            foreach($q->rows as $r){$id=(int)$r['article_id'];if(!isset($rows[$id])){$rows[$id]=array('id'=>$id,'name'=>(string)$r['name'],'score'=>82,'reason'=>'manufacturer');}}
        }
        foreach($this->suggestArticlesByTokens(isset($source['tokens'])?$source['tokens']:array(),80) as $r){
            $id=(int)$r['id']; if(!isset($rows[$id])){$rows[$id]=$r;} elseif((int)$r['score']>(int)$rows[$id]['score']){$rows[$id]=$r;}
        }
        $rows=array_values($rows);
        usort($rows,static function($a,$b){return ((int)$b['score']<=> (int)$a['score']) ?: ((int)$a['id']<=> (int)$b['id']);});
        return array_slice($rows,0,$limit);
    }

    private function suggestArticlesByTokens(array $tokens, int $limit): array {
        if (!$tokens || !$this->tableExists('article') || !$this->tableExists('article_description')) { return array(); }
        $languageId=(int)$this->config->get('config_language_id');
        $likes=$this->articleTokenConditions($tokens,'ad');
        if(!$likes)return array();
        $limit=max(1,min(100,$limit));
        $q=$this->db->query("SELECT a.article_id,ad.name,ad.tag,ad.meta_keyword FROM `".DB_PREFIX."article` a INNER JOIN `".DB_PREFIX."article_description` ad ON (ad.article_id=a.article_id AND ad.language_id='".$languageId."') WHERE a.status='1' AND a.date_available<=NOW() AND (".implode(' OR ',$likes).") ORDER BY a.viewed DESC,a.sort_order ASC,a.article_id ASC LIMIT ".$limit);
        $rows=array();
        foreach($q->rows as $row){$overlap=$this->tokenOverlap($tokens,$this->tokens((string)$row['name'].' '.(string)$row['tag'].' '.(string)$row['meta_keyword']));if($overlap<2)continue;$rows[]=array('id'=>(int)$row['article_id'],'name'=>(string)$row['name'],'score'=>min(85,35+$overlap*12),'reason'=>'text:'.$overlap);}
        usort($rows,static function($a,$b){return ((int)$b['score']<=> (int)$a['score']) ?: ((int)$a['id']<=> (int)$b['id']);});
        return $rows;
    }

    private function suggestProductsByTokens(array $tokens, int $limit): array {
        if(!$tokens)return array();
        $languageId=(int)$this->config->get('config_language_id');
        $likes=array();
        foreach(array_slice($tokens,0,5) as $token){$e=$this->db->escape($token);$likes[]="(pd.name LIKE '%".$e."%' OR pd.tag LIKE '%".$e."%' OR p.model LIKE '%".$e."%')";}
        if(!$likes)return array();
        $stockSql=$this->boolSetting('codecart_relation_in_stock_only',true)?" AND p.quantity>0":'';
        $limit=max(1,min(120,$limit));
        $q=$this->db->query("SELECT p.product_id,p.quantity,p.model,pd.name,pd.tag FROM `".DB_PREFIX."product` p INNER JOIN `".DB_PREFIX."product_description` pd ON (pd.product_id=p.product_id AND pd.language_id='".$languageId."') WHERE p.status='1' AND p.date_available<=NOW()".$stockSql." AND (".implode(' OR ',$likes).") ORDER BY p.quantity DESC,p.sort_order ASC,p.product_id ASC LIMIT ".$limit);
        $rows=array();
        foreach($q->rows as $row){$overlap=$this->tokenOverlap($tokens,$this->tokens((string)$row['name'].' '.(string)$row['model'].' '.(string)$row['tag']));if($overlap<2)continue;$score=min(80,30+$overlap*12+((int)$row['quantity']>0?3:0));$rows[]=array('id'=>(int)$row['product_id'],'name'=>(string)$row['name'],'score'=>$score,'reason'=>'text:'.$overlap);}
        usort($rows,static function($a,$b){return ((int)$b['score']<=> (int)$a['score']) ?: ((int)$a['id']<=> (int)$b['id']);});
        return $rows;
    }

    private function articleTokenConditions(array $tokens, string $alias): array {
        $conditions=array();
        foreach(array_slice($tokens,0,5) as $token){$e=$this->db->escape($token);$conditions[]="(".$alias.".name LIKE '%".$e."%' OR ".$alias.".tag LIKE '%".$e."%' OR ".$alias.".meta_keyword LIKE '%".$e."%')";}
        return $conditions;
    }

    private function excludeManualProductTargets(int $productId, string $targetType, array $rows): array {
        if(!$rows)return array();
        $table=$targetType==='product'?'product_related':'product_related_article';
        $sourceColumn='product_id';
        $column=$targetType==='product'?'related_id':'article_id';
        if(!$this->tableExists($table))return $rows;
        $q=$this->db->query("SELECT `".$column."` AS target_id FROM `".DB_PREFIX.$table."` WHERE `".$sourceColumn."`='".(int)$productId."'");
        $exclude=array();foreach($q->rows as $r){$exclude[(int)$r['target_id']]=true;}
        return array_values(array_filter($rows,static function($r)use($exclude){return !isset($exclude[(int)$r['id']]);}));
    }

    private function excludeManualCategoryTargets(int $categoryId, string $targetType, array $rows): array {
        if(!$rows)return array();
        $table=$targetType==='product'?'product_related_wb':'article_related_wb';
        $column=$targetType==='product'?'product_id':'article_id';
        if(!$this->tableExists($table))return $rows;
        $q=$this->db->query("SELECT `".$column."` AS target_id FROM `".DB_PREFIX.$table."` WHERE category_id='".(int)$categoryId."'");
        $exclude=array();foreach($q->rows as $r){$exclude[(int)$r['target_id']]=true;}
        return array_values(array_filter($rows,static function($r)use($exclude){return !isset($exclude[(int)$r['id']]);}));
    }

    private function excludeManualArticleTargets(int $articleId, string $targetType, array $rows): array {
        if(!$rows)return array();
        $table=$targetType==='product'?'article_related_product':'article_related';
        $column=$targetType==='product'?'product_id':'related_id';
        if(!$this->tableExists($table))return $rows;
        $q=$this->db->query("SELECT `".$column."` AS target_id FROM `".DB_PREFIX.$table."` WHERE article_id='".(int)$articleId."'");
        $exclude=array();foreach($q->rows as $r){$exclude[(int)$r['target_id']]=true;}
        return array_values(array_filter($rows,static function($r)use($exclude){return !isset($exclude[(int)$r['id']]);}));
    }

    private function branchCategories(array $categoryIds): array {
        $categoryIds = array_values(array_unique(array_filter(array_map('intval', $categoryIds))));
        if (!$categoryIds) { return array(); }
        $query = $this->db->query("SELECT DISTINCT category_id FROM `" . DB_PREFIX . "category_path` WHERE path_id IN (" . implode(',', $categoryIds) . ") ORDER BY category_id ASC LIMIT 1500");
        $ids = $categoryIds;
        foreach ($query->rows as $row) { $ids[] = (int)$row['category_id']; }
        return array_values(array_unique(array_filter($ids)));
    }

    private function sharedAttributeCounts(array $candidateIds, array $attributeIds, int $sourceId): array {
        $candidateIds = array_values(array_unique(array_filter(array_map('intval', $candidateIds))));
        $attributeIds = array_values(array_unique(array_filter(array_map('intval', $attributeIds))));
        if (!$candidateIds || !$attributeIds || $sourceId < 1 || !$this->boolSetting('codecart_relation_use_attributes', true)) { return array(); }
        $languageId = (int)$this->config->get('config_language_id');
        $query = $this->db->query("SELECT p.product_id, COUNT(DISTINCT p.attribute_id) AS total FROM `" . DB_PREFIX . "product_attribute` p INNER JOIN `" . DB_PREFIX . "product_attribute` src ON src.attribute_id=p.attribute_id AND src.language_id=p.language_id AND src.product_id=" . $sourceId . " WHERE p.language_id=" . $languageId . " AND p.product_id IN (" . implode(',', $candidateIds) . ") AND p.attribute_id IN (" . implode(',', $attributeIds) . ") AND TRIM(p.text)<>'' AND LOWER(TRIM(p.text))=LOWER(TRIM(src.text)) GROUP BY p.product_id");
        $counts = array();
        foreach ($query->rows as $row) { $counts[(int)$row['product_id']] = (int)$row['total']; }
        return $counts;
    }

    private function upsertRelation(string $sourceType, int $sourceId, string $targetType, int $targetId, string $relationType, string $origin, int $score, string $reason): void {
        if ($sourceId < 1 || $targetId < 1 || ($sourceType === $targetType && $sourceId === $targetId)) { return; }
        $score = max(0, min(100, $score));
        $reason = substr($reason, 0, 255);
        $sql = "INSERT INTO `" . DB_PREFIX . "codecart_relation` SET source_type='" . $this->db->escape($sourceType) . "', source_id='" . (int)$sourceId . "', target_type='" . $this->db->escape($targetType) . "', target_id='" . (int)$targetId . "', relation_type='" . $this->db->escape($relationType) . "', origin='" . $this->db->escape($origin) . "', score='" . (int)$score . "', reason='" . $this->db->escape($reason) . "', status='1', date_added=NOW(), date_modified=NOW() ON DUPLICATE KEY UPDATE score=VALUES(score), reason=VALUES(reason), status='1', date_modified=NOW()";
        $this->db->query($sql);
    }

    private function tokens(string $value): array {
        $value = html_entity_decode(strip_tags($value), ENT_QUOTES, 'UTF-8');
        $value = mb_strtolower($value, 'UTF-8');
        $parts = preg_split('/[^\p{L}\p{N}]+/u', $value, -1, PREG_SPLIT_NO_EMPTY);
        $stop = array('для'=>1,'with'=>1,'the'=>1,'and'=>1,'або'=>1,'или'=>1,'та'=>1,'из'=>1,'від'=>1,'from'=>1,'product'=>1,'товар'=>1,'how'=>1,'what'=>1,'which'=>1,'your'=>1,'best'=>1,'buy'=>1,'guide'=>1,'choose'=>1,'купити'=>1,'купить'=>1,'вибрати'=>1,'выбрать'=>1,'вибір'=>1,'выбор'=>1,'правильно'=>1,'кращий'=>1,'лучший'=>1,'поради'=>1,'советы'=>1,'ціна'=>1,'цена'=>1,'товари'=>1,'товары'=>1,'україні'=>1,'украине'=>1,'equipment'=>1,'обладнання'=>1,'оборудование'=>1);
        $tokens = array();
        foreach ((array)$parts as $part) {
            if (mb_strlen($part, 'UTF-8') < 3 || isset($stop[$part])) { continue; }
            $tokens[$part] = true;
            if (count($tokens) >= 12) { break; }
        }
        return array_keys($tokens);
    }

    private function tokenOverlap(array $a, array $b): int {
        if (!$a || !$b) { return 0; }
        return count(array_intersect($a, $b));
    }



    /** Keep expensive candidate selection bounded to a short lifetime.
     * Visibility is rechecked on every cache hit. Native writes bump a revision.
     */
    /** Keep revision keys longer than result entries, using the active backend. */
    private static function setMixedEntry($cache,string $key,$value,int $seconds): void {
        if (method_exists($cache,'setFor')) { $cache->setFor($key,$value,$seconds); }
        else { $cache->set($key,$value); }
    }

    public static function invalidateMixedCache($registry,string $scope='all'): void {
        try {
            $cache=$registry->get('cache');
            if ($cache) {
                $revisionKey=$scope==='editorial'?'relation_editorial_revision':'relation_mixed_revision';
                self::setMixedEntry($cache,$revisionKey,bin2hex(random_bytes(12)),604800);
            }
        } catch (\Throwable $e) {
            // Cache unavailability must not prevent an editorial/catalog write.
        }
    }

    /** Invalidate an existing entity and cached selections depending on it.
     * Newly eligible candidates are discovered on daily expiry; structural and
     * manual relationship changes retain the wider domain invalidation.
     */
    public static function invalidateEntityCache($registry,string $type,int $id): void {
        if ($id<1 || !in_array($type,array('product','article','news','category','blog_category','news_category'),true)) { return; }
        try {
            $cache=$registry->get('cache');
            if ($cache) { self::setMixedEntry($cache,'relation_entity_revision.'.$type.'.'.$id,bin2hex(random_bytes(12)),604800); }
        } catch (\Throwable $e) { }
    }

    private function entityRevision($cache,string $type,int $id): string {
        if ($id<1 || !in_array($type,array('product','article','news','category','blog_category','news_category'),true)) { return '0'; }
        $revision=$cache->get('relation_entity_revision.'.$type.'.'.$id);
        return is_string($revision)&&$revision!==''?$revision:'0';
    }

    private function mixedCacheKey(string $kind,string $type,int $id,int $limit,string $sourceTitle): string {
        try {
            $cache=$this->registry->get('cache');
            if (!$cache) { return ''; }
            $revision=$cache->get('relation_mixed_revision');
            if (!is_string($revision) || $revision==='') {
                $revision=bin2hex(random_bytes(12));
                self::setMixedEntry($cache,'relation_mixed_revision',$revision,604800);
            }
            if ($kind==='articles' || $kind==='products') {
                $editorial=$cache->get('relation_editorial_revision');
                if (!is_string($editorial) || $editorial==='') {
                    $editorial=bin2hex(random_bytes(12));
                    self::setMixedEntry($cache,'relation_editorial_revision',$editorial,604800);
                }
                $revision.=':'.$editorial;
            }
            $this->mixedRevision=$revision.':'.$this->entityRevision($cache,$type,$id);
            $this->mixedKind=$kind;
            // Keep stable result keys across revisions, avoiding abandoned files.
            return 'relation_mixed.v8.'.hash('sha256',json_encode(array($kind,$type,$id,$limit,$sourceTitle,(int)$this->config->get('config_language_id'),(int)$this->config->get('config_store_id'),$this->boolSetting('config_noindex_status',false),$this->boolSetting('codecart_relation_in_stock_only',true),$this->boolSetting('codecart_relation_source_native',true),$this->boolSetting('codecart_relation_source_news',true),$this->boolSetting('codecart_relation_use_manufacturer',true),$this->boolSetting('codecart_relation_use_attributes',true),$this->relevanceMode(),$this->productWeights(),$this->intSetting('codecart_relation_min_score',45,35,90),hash('sha256',(string)$this->config->get('codecart_search_synonyms_'.(int)$this->config->get('config_language_id'))))));
        } catch (\Throwable $e) { return ''; }
    }

    private function readMixedCache(string $key): ?array {
        if ($key==='') { return null; }
        try {
            $cache=$this->registry->get('cache');
            $entry=$cache->get($key);
            if (is_array($entry) && isset($entry['expires'],$entry['rows'],$entry['revision'],$entry['dependencies']) && $entry['revision']===$this->mixedRevision && (int)$entry['expires']>time() && is_array($entry['rows']) && is_array($entry['dependencies'])) {
                foreach ($entry['dependencies'] as $dependency) {
                    if ($this->entityRevision($cache,(string)$dependency['type'],(int)$dependency['id'])!==$dependency['revision']) { return null; }
                }
                return $entry['rows'];
            }
        } catch (\Throwable $e) { }
        return null;
    }

    private function writeMixedCache(string $key,array $rows): void {
        if ($key==='') { return; }
        try {
            $cache=$this->registry->get('cache');
            $dependencies=array();
            foreach ($rows as $row) {
                $type=$this->mixedKind==='articles'?($row['_source']??'article'):'product';
                $id=(int)($this->mixedKind==='articles'?($row['article_id']??0):($row['id']??0));
                if ($id<1) { continue; }
                $dependencies[$type.':'.$id]=array('type'=>$type,'id'=>$id,'revision'=>$this->entityRevision($cache,$type,$id));
            }
            self::setMixedEntry($cache,$key,array('expires'=>time()+self::MIXED_CACHE_SECONDS,'revision'=>$this->mixedRevision,'rows'=>$rows,'dependencies'=>array_values($dependencies)),self::MIXED_CACHE_SECONDS);
        } catch (\Throwable $e) { }
    }

    private function articleVisibilitySql(string $target,string $alias): string {
        if ($target==='news') { return " AND ".$alias.".date_added<=NOW()"; }
        $where=" AND ".$alias.".date_available<=NOW()";
        if ($this->config->get('config_noindex_status')) { $where.=" AND ".$alias.".noindex>0"; }
        return $where;
    }

    private function visibleCachedArticles(array $cards,int $language,int $store): ?array {
        $visible=array();
        foreach (array('article','news') as $type) {
            $ids=array();
            foreach ($cards as $card) {
                if ($card['_source']===$type) { $ids[]=(int)$card['article_id']; }
            }
            if (!$ids) { continue; }
            $base=$type==='article'?'article':'uni_news_story';
            $key=$type==='article'?'article_id':'news_id';
            if (!$this->tableExists($base) || !$this->tableExists($base.'_description') || !$this->tableExists($base.'_to_store')) { return null; }
            $q=$this->db->query("SELECT b.$key AS article_id,b.image,b.date_added,b.viewed,d.name,d.meta_description AS description FROM ".DB_PREFIX.$base." b JOIN ".DB_PREFIX.$base."_description d ON d.$key=b.$key AND d.language_id=".$language." JOIN ".DB_PREFIX.$base."_to_store st ON st.$key=b.$key AND st.store_id=".$store." WHERE b.status=1".$this->articleVisibilitySql($type,'b')." AND b.$key IN (".implode(',',array_unique($ids)).")");
            foreach ($q->rows as $row) { $visible[$type.':'.(int)$row['article_id']]=$row; }
        }
        foreach ($cards as $i=>$card) {
            $key=$card['_source'].':'.(int)$card['article_id'];
            if (!isset($visible[$key]) || $visible[$key]['name']!==$card['name']) { return null; }
            $cards[$i]=array_replace($card,$visible[$key]);
        }
        return $cards;
    }

    private function visibleCachedProducts(array $rows,int $language,int $store): bool {
        if (!$rows) { return true; }
        $ids=array_map('intval',array_column($rows,'id'));
        $where=$this->config->get('config_noindex_status')?" AND p.noindex>0":"";
        $q=$this->db->query("SELECT p.product_id,p.quantity,d.name FROM ".DB_PREFIX."product p JOIN ".DB_PREFIX."product_description d ON d.product_id=p.product_id AND d.language_id=".$language." JOIN ".DB_PREFIX."product_to_store st ON st.product_id=p.product_id AND st.store_id=".$store." WHERE p.status=1 AND p.date_available<=NOW()".$where." AND p.product_id IN (".implode(',',$ids).")");
        $visible=array();
        foreach($q->rows as $row){$visible[(int)$row['product_id']]=$row;}
        foreach($rows as $row){
            $id=(int)$row['id'];
            if (!isset($visible[$id]) || $visible[$id]['name']!==$row['name']) { return false; }
            if (empty($row['manual']) && $this->boolSetting('codecart_relation_in_stock_only',true) && (int)$visible[$id]['quantity']<1) { return false; }
        }
        return true;
    }

    /**
     * Unified article cards for the existing layout modules. Source types are
     * deliberately separate: article_id and news_id can overlap.
     * Read-only; manual relationships precede textual suggestions.
     */
    public function recommendedArticleCards(string $type, int $id, int $limit = 6, bool $preview = false): array {
        if (!($preview ? $this->enabled() : $this->storefrontEnabled()) || !in_array($type, array('product','category','article','news','blog_category','news_category','latest'), true)) { return array(); }
        if ($limit < 1) { return array(); }
        $limit = min(30, $limit);
        $language = (int)$this->config->get('config_language_id');
        $store = (int)$this->config->get('config_store_id');
        $sources = array(
            'product'=>array('product','product_id'),
            'category'=>array('category','category_id'),
            'article'=>array('article','article_id'),
            'news'=>array('uni_news_story','news_id'),
            'blog_category'=>array('blog_category','blog_category_id'),
            'news_category'=>array('uni_news_category','category_id')
        );
        $tokens = array();
        $sourceTitle = '';
        if ($type !== 'latest') {
            if ($id < 1) { return array(); }
            list($base,$key) = $sources[$type];
            if (!$this->tableExists($base) || !$this->tableExists($base.'_description') || !$this->tableExists($base.'_to_store')) { return array(); }
            $extraFields=$type==='article'?",d.tag,d.meta_keyword,d.meta_description,LEFT(d.description,2000) AS topic_body":($type==='product'?",d.tag,d.meta_keyword,d.meta_description":"");
            $q = $this->db->query("SELECT d.name".$extraFields." FROM ".DB_PREFIX.$base." b JOIN ".DB_PREFIX.$base."_description d ON d.$key=b.$key AND d.language_id=".$language." JOIN ".DB_PREFIX.$base."_to_store st ON st.$key=b.$key AND st.store_id=".$store." WHERE b.$key=".$id." AND b.status=1".(in_array($type,array('product','article'),true)?" AND b.date_available<=NOW()":"")." LIMIT 1");
            if (!$q->num_rows) { return array(); }
            $sourceTitle = $this->normalizedArticleTitle((string)$q->row['name']);
            $tokens = $this->sourceTopicTokens($q->row);
        }
        $cacheKey=$preview?'':$this->mixedCacheKey('articles',$type,$id,$limit,$sourceTitle.':'.implode('|',$tokens));
        $cached=$this->readMixedCache($cacheKey);
        if ($cached!==null) {
            $visible=$this->visibleCachedArticles($cached,$language,$store);
            if ($visible!==null) { return $visible; }
        }
        $cards = array();
        foreach (array('article','news') as $target) {
            if (!$this->boolSetting($target==='article'?'codecart_relation_source_native':'codecart_relation_source_news',true)) { continue; }
            // The archive already lists articles from its own source.
            if (($type==='blog_category' && $target==='article') || ($type==='news_category' && $target==='news')) { continue; }
            list($base,$key) = $sources[$target];
            if (!$this->tableExists($base) || !$this->tableExists($base.'_description') || !$this->tableExists($base.'_to_store')) { continue; }
            $manual = $this->articleManualPredicates($type,$id,$target,$store);
            $manualSql = $manual ? '('.implode(' OR ',$manual).')' : '0=1';
            $text = array();
            foreach ($this->topicSearchTerms($tokens) as $token) {
                $escaped=$this->db->escape($token);
                $text[] = $target==='article'?"(d.name LIKE '%".$escaped."%' OR d.tag LIKE '%".$escaped."%' OR d.meta_keyword LIKE '%".$escaped."%')":"d.name LIKE '%".$escaped."%'";
            }
            if ($type !== 'latest' && !$manual && !$text) { continue; }
            $where = "b.status=1 AND d.language_id=".$language." AND st.store_id=".$store." AND TRIM(d.name)<>''";
            $where .= $this->articleVisibilitySql($target,'b');
            if ($type === $target) { $where .= " AND b.$key<>".$id; }
            if ($type !== 'latest') {
                $indexed=$target==='article'?$this->indexedArticleCandidates($tokens,$language,$store,$type==='article'?$id:0):null;
                $automatic=$indexed===null?($text?'('.implode(' OR ',$text).')':'0=1'):($indexed?'b.'.$key.' IN ('.implode(',',$indexed).')':'0=1');
                $where .= " AND (".$manualSql." OR ".$automatic.")";
            }
            // Rank lexical matches before applying the candidate cap; recent
            // low-relevance posts must not crowd out stronger older candidates.
            $lexicalOrder=$text?', ('.implode(' + ',array_map(static function($x){return '('.$x.')';},$text)).') DESC':'';
            // Bound the candidate pool; do not load full article bodies for scoring.
            $topicFields=$target==='article' && $type!=='latest'?",d.tag,d.meta_keyword,LEFT(d.description,2000) AS topic_body":"";
            $q = $this->db->query("SELECT b.$key AS article_id,b.image,b.date_added,b.viewed,d.name,d.meta_description AS description".$topicFields.",CASE WHEN ".$manualSql." THEN 1 ELSE 0 END AS manual_match FROM ".DB_PREFIX.$base." b JOIN ".DB_PREFIX.$base."_description d ON d.$key=b.$key JOIN ".DB_PREFIX.$base."_to_store st ON st.$key=b.$key WHERE ".$where." ORDER BY manual_match DESC".$lexicalOrder.",b.date_added DESC,b.$key DESC LIMIT ".($type==='latest'?min(120,$limit*3):120));
            foreach ($q->rows as $row) {
                $score = $type==='latest' ? 0 : $this->articleRecommendationScore($tokens,$this->topicTokens((string)$row['name']),!empty($row['manual_match']),$this->supportTopicTokens($row));
                if ($type !== 'latest' && !$score) { continue; }
                unset($row['tag'],$row['meta_keyword'],$row['topic_body']);
                $row['_source'] = $target;
                $row['_score'] = $score;
                $row['rating'] = 0;
                $row['reviews'] = 0;
                $cards[] = $row;
            }
        }
        usort($cards,static function($a,$b){
            return ((int)$b['_score']<=>(int)$a['_score']) ?: strcmp((string)$b['date_added'],(string)$a['date_added']) ?: strcmp($a['_source'],$b['_source']) ?: ((int)$a['article_id']<=>(int)$b['article_id']);
        });
        $result = array();
        $seen = array();
        foreach ($cards as $card) {
            $title = $this->normalizedArticleTitle((string)$card['name']);
            if ($title==='' || isset($seen[$title]) || (in_array($type,array('article','news'),true) && $title===$sourceTitle)) { continue; }
            $seen[$title] = true;
            $result[] = $card;
            if (count($result)>=$limit) { break; }
        }
        $this->writeMixedCache($cacheKey,$result);
        return $result;
    }


    /**
     * Products related to either article source. Explicit editorial links
     * are retained even if out of stock; generated suggestions honor stock.
     */
    public function recommendedArticleProductIds(string $type,int $id,int $limit=8,bool $preview=false): array {
        return array_column($this->recommendedArticleProductRows($type,$id,$limit,$preview),'id');
    }

    private function recommendedArticleProductRows(string $type,int $id,int $limit,bool $preview): array {
        if (!($preview ? $this->enabled() : $this->storefrontEnabled()) || !in_array($type,array('article','news','blog_category','news_category'),true) || $id<1) { return array(); }
        if ($limit<1) { return array(); }
        $limit=min(24,$limit);
        $sources=array('article'=>array('article','article_id'),'news'=>array('uni_news_story','news_id'),'blog_category'=>array('blog_category','blog_category_id'),'news_category'=>array('uni_news_category','category_id'));
        list($base,$key)=$sources[$type];
        $store=(int)$this->config->get('config_store_id');
        $language=(int)$this->config->get('config_language_id');
        if (!$this->tableExists($base) || !$this->tableExists($base.'_description') || !$this->tableExists($base.'_to_store')) { return array(); }
        $extraFields=$type==='article'?",d.tag,d.meta_keyword,d.meta_description,LEFT(d.description,2000) AS topic_body":"";
        $q=$this->db->query("SELECT d.name".$extraFields." FROM ".DB_PREFIX.$base." b JOIN ".DB_PREFIX.$base."_description d ON d.$key=b.$key AND d.language_id=".$language." JOIN ".DB_PREFIX.$base."_to_store st ON st.$key=b.$key AND st.store_id=".$store." WHERE b.$key=".$id." AND b.status=1".($type==='article'?" AND b.date_available<=NOW()":"")." LIMIT 1");
        if (!$q->num_rows) { return array(); }
        $tokens=$this->sourceTopicTokens($q->row);
        $cacheKey=$preview?'':$this->mixedCacheKey('products',$type,$id,$limit,(string)$q->row['name'].':'.implode('|',$tokens));
        $cached=$this->readMixedCache($cacheKey);
        if ($cached!==null && $this->visibleCachedProducts($cached,$language,$store)) { return $cached; }
        $manual=array();
        $native=in_array($type,array('article','blog_category'),true);
        $linkKey=$native?'article_id':'news_id';
        foreach ($native?array('article_related_product','product_related_article'):array('uni_news_product_related') as $table) {
            if (!$this->tableExists($table)) { continue; }
            if ($type==='article' || $type==='news') {
                $manual[]="EXISTS (SELECT 1 FROM ".DB_PREFIX.$table." r WHERE r.product_id=p.product_id AND r.$linkKey=".$id.")";
            } else {
                $map=$native?'article_to_blog_category':'uni_news_story_to_category';
                $articleBase=$native?'article':'uni_news_story';
                if (!$this->tableExists($map) || !$this->tableExists($articleBase) || !$this->tableExists($articleBase.'_to_store') || !$this->tableExists($articleBase.'_description')) { continue; }
                $visible=$native?" AND a.date_available<=NOW()":"";
                if ($native && $this->config->get('config_noindex_status')) { $visible.=" AND a.noindex>0"; }
                $manual[]="EXISTS (SELECT 1 FROM ".DB_PREFIX.$table." r JOIN ".DB_PREFIX.$map." m ON m.$linkKey=r.$linkKey JOIN ".DB_PREFIX.$articleBase." a ON a.$linkKey=r.$linkKey AND a.status=1".$visible." JOIN ".DB_PREFIX.$articleBase."_to_store ast ON ast.$linkKey=a.$linkKey AND ast.store_id=".$store." JOIN ".DB_PREFIX.$articleBase."_description ad ON ad.$linkKey=a.$linkKey AND ad.language_id=".$language." WHERE r.product_id=p.product_id AND m.$key=".$id.")";
            }
        }
        $manualSql=$manual?'('.implode(' OR ',$manual).')':'0=1';
        $text=array();
        foreach ($this->topicSearchTerms($tokens) as $token) { $text[]="d.name LIKE '%".$this->db->escape($token)."%'"; }
        if (!$manual && !$text) { return array(); }
        $stock=$this->boolSetting('codecart_relation_in_stock_only',true)?" AND p.quantity>0":"";
        $where="p.status=1 AND p.date_available<=NOW() AND d.language_id=".$language." AND st.store_id=".$store;
        if ($this->config->get('config_noindex_status')) { $where.=" AND p.noindex>0"; }
        $indexed=$this->indexedProductCandidates($tokens,$store,$language);
        $automatic=$indexed===null?($text?'('.implode(' OR ',$text).')':'0=1'):($indexed?'p.product_id IN ('.implode(',',$indexed).')':'0=1');
        $where.=" AND (".$manualSql." OR (".$automatic.$stock."))";
        $lexicalOrder=$text?', ('.implode(' + ',array_map(static function($x){return '('.$x.')';},$text)).') DESC':'';
        $q=$this->db->query("SELECT p.product_id,d.name,d.tag,d.meta_keyword,p.model,p.sku,p.mpn,CASE WHEN ".$manualSql." THEN 1 ELSE 0 END AS manual_match FROM ".DB_PREFIX."product p JOIN ".DB_PREFIX."product_description d ON d.product_id=p.product_id JOIN ".DB_PREFIX."product_to_store st ON st.product_id=p.product_id WHERE ".$where." ORDER BY manual_match DESC".$lexicalOrder.",p.product_id ASC LIMIT 120");
        $rows=array();
        foreach($q->rows as $row){
            $titleTokens=$this->topicTokens((string)$row['name']);
            $support=$this->topicTokens((string)$row['tag'].' '.(string)$row['meta_keyword'].' '.(string)$row['model'].' '.(string)$row['sku'].' '.(string)$row['mpn']);
            $score=$this->articleRecommendationScore($tokens,$titleTokens,!empty($row['manual_match']),$support);
            if($score){$rows[]=array('id'=>(int)$row['product_id'],'score'=>$score,'name'=>$row['name'],'manual'=>!empty($row['manual_match']),'reason'=>!empty($row['manual_match'])?'manual':'topic');}
        }
        usort($rows,static function($a,$b){return ($b['score']<=>$a['score'])?:($a['id']<=>$b['id']);});
        $rows=array_slice($rows,0,$limit);
        $this->writeMixedCache($cacheKey,$rows);
        return $rows;
    }

    /** Existing UniShop2 product cards should not be rendered twice. */
    public function manualNewsProductIds(int $id): array {
        if ($id<1 || !$this->tableExists('uni_news_product_related')) { return array(); }
        $q=$this->db->query("SELECT product_id FROM ".DB_PREFIX."uni_news_product_related WHERE news_id=".$id);
        return array_map('intval',array_column($q->rows,'product_id'));
    }


    /** Read-only storefront-equivalent preview, with typed IDs. Never writes manual or rule relations. */
    public function previewMixedRecommendations(string $type,int $id,int $articleLimit=6,int $productLimit=8,bool $preview=true): array {
        if (!($preview?$this->enabled():$this->storefrontEnabled())) { return array('articles'=>array(),'products'=>array()); }
        $articles=$this->recommendedArticleCards($type,$id,$articleLimit,$preview);
        $products=array();
        if (in_array($type,array('article','news','blog_category','news_category'),true)) {
            $products=$this->recommendedArticleProductRows($type,$id,$productLimit,$preview);
        } elseif ($type==='product' && $preview && $productLimit>0) {
            $products=$this->recommendedAnalogRows($id,$productLimit,true);
        }
        return array('articles'=>$articles,'products'=>$products);
    }

    /** Exact compact catalog identifiers; never treat a bare dimension as a part code. */
    private function catalogCodes(string $value): array {
        preg_match_all('/[\p{L}\p{N}]+(?:[-.\/][\p{L}\p{N}]+)*/u',mb_strtolower($value,'UTF-8'),$matches);
        $codes=array();
        foreach ($matches[0] as $part) {
            $code=preg_replace('/[^\p{L}\p{N}]/u','',$part);
            if (mb_strlen($code,'UTF-8')>=5 && preg_match('/\p{N}/u',$code) && (preg_match('/\p{L}/u',$code) || mb_strlen($code,'UTF-8')>=7)) { $codes[$code]=$code; }
            if (count($codes)>=8) { break; }
        }
        return array_values($codes);
    }

    private function normalizedArticleTitle(string $value): string {
        $title=mb_strtolower(trim(strip_tags(html_entity_decode($value,ENT_QUOTES,'UTF-8'))),'UTF-8');
        return trim((string)preg_replace('/[^\p{L}\p{N}]+/u',' ',$title));
    }

    private function sourceTopicTokens(array $row): array {
        $title=$this->topicTokens((string)($row['name']??''));
        $meta=$this->topicTokens((string)($row['tag']??'').' '.(string)($row['meta_keyword']??''));
        // Keep author-supplied tags/keywords as the next strongest signals.
        return array_slice(array_values(array_unique(array_merge($title,$meta))),0,16);
    }

    private function supportTopicTokens(array $row): array {
        $out=array();
        foreach (array('tag','meta_keyword','description','topic_body') as $field) {
            $out=array_merge($out,$this->topicTokens((string)($row[$field]??'')));
        }
        return array_slice(array_values(array_unique($out)),0,36);
    }

    /** Native article full-text lookup. The index is created by the installer
     * or upgrade, never by a storefront request. UniShop2 keeps its compatible
     * selection path; its proprietary schema is not changed.
     */
    private function indexedArticleCandidates(array $tokens,int $language,int $store,int $exclude): ?array {
        if (!$tokens) { return null; }
        try {
            if ($this->articleFulltextAvailable===null) {
                $q=$this->db->query("SHOW INDEX FROM `".DB_PREFIX."article_description` WHERE Key_name='cc_relation_topic' AND Index_type='FULLTEXT'");
                $columns=array();
                foreach ($q->rows as $row) { $columns[(int)$row['Seq_in_index']]=(string)$row['Column_name']; }
                ksort($columns);
                $this->articleFulltextAvailable=array_values($columns)===array('name','tag','meta_keyword','meta_description','description');
            }
            if (!$this->articleFulltextAvailable) { return null; }
            $terms=array();
            foreach ($this->topicSearchTerms($tokens) as $term) {
                if (mb_strlen($term,'UTF-8')>=3 && preg_match('/^[\p{L}\p{N}]+$/u',$term)) { $terms[]=$term.'*'; }
            }
            if (!$terms) { return null; }
            $match="MATCH(d.name,d.tag,d.meta_keyword,d.meta_description,d.description) AGAINST ('".$this->db->escape(implode(' ',$terms))."' IN BOOLEAN MODE)";
            $where="d.language_id=".$language." AND st.store_id=".$store." AND b.status=1".$this->articleVisibilitySql('article','b').($exclude>0?" AND d.article_id<>".$exclude:"");
            $q=$this->db->query("SELECT d.article_id,".$match." AS relevance FROM `".DB_PREFIX."article_description` d JOIN `".DB_PREFIX."article` b ON b.article_id=d.article_id JOIN `".DB_PREFIX."article_to_store` st ON st.article_id=d.article_id WHERE ".$match." AND ".$where." ORDER BY relevance DESC,d.article_id ASC LIMIT 240");
            // Stopwords/engine-specific token length can yield no results;
            // preserve the compatibility search in that case.
            return $q->num_rows?array_map('intval',array_column($q->rows,'article_id')):null;
        } catch (\Throwable $e) { return null; }
    }

    /** Use the installed native inverted index only when its generation is complete.
     * Bounded prefix ranges allow normalized inflections. No DDL or rebuild on requests.
     * Null means the legacy compatibility path is required.
     */
    private function indexedProductCandidates(array $tokens,int $store,int $language): ?array {
        if (!$tokens || !$this->tableExists('codecart_search_index_state') || !$this->tableExists('codecart_search_term')) { return null; }
        try {
            $state=$this->db->query("SELECT generation,ready FROM ".DB_PREFIX."codecart_search_index_state WHERE store_id=".$store." AND language_id=".$language." LIMIT 1");
            if (!$state->num_rows || !(int)$state->row['ready']) { return null; }
            $terms=array();
            foreach ($this->topicSearchTerms($tokens) as $token) {
                $escaped=$this->db->escape($token);
                $terms[]=mb_strlen($token,'UTF-8')>=6?"term LIKE '".$escaped."%'":"term='".$escaped."'";
            }
            if (!$terms) { return null; }
            $q=$this->db->query("SELECT product_id,COUNT(DISTINCT term) AS matches FROM ".DB_PREFIX."codecart_search_term WHERE store_id=".$store." AND language_id=".$language." AND generation=".(int)$state->row['generation']." AND (".implode(' OR ',$terms).") GROUP BY product_id ORDER BY matches DESC,product_id ASC LIMIT 240");
            return array_map('intval',array_column($q->rows,'product_id'));
        } catch (\Throwable $e) { return null; }
    }

    private function synonymGroups(): array {
        $raw=(string)$this->config->get('codecart_search_synonyms_'.(int)$this->config->get('config_language_id'));
        if ($this->topicSynonyms===null || $this->topicSynonymConfig!==$raw) {
            $this->topicSynonymConfig=$raw;
            $this->topicSynonyms=array();
            $groups=$raw!=='' && class_exists(SmartSearch::class)?SmartSearch::parseSynonyms($raw):array();
            foreach ($groups as $word=>$equivalents) {
                $choices=array();
                foreach ($equivalents as $equivalent) { $choices=array_merge($choices,$this->topicTokens($equivalent)); }
                foreach ($this->topicTokens($word) as $term) {
                    $this->topicSynonyms[$term]=array_values(array_unique(array_merge($this->topicSynonyms[$term]??array(),$choices)));
                }
            }
        }
        return $this->topicSynonyms;
    }

    /** Conservative normalization: keep original names for display, normalize only matching terms. */
    private function topicTokens(string $value): array {
        $out=array();
        foreach ($this->tokens($value) as $token) {
            if (preg_match('/^[\p{Cyrillic}]{7,}$/u',$token)) {
                $stem=preg_replace('/(?:ами|ями|ого|ому|ими|ыми|ій|ий|ої|ой|ів|ов|ах|ях|ам|ям|ом|ем|а|я|и|ы|і|у|ю|е|є)$/u','',$token);
                if (mb_strlen($stem,'UTF-8')>=6) { $token=$stem; }
            } elseif (preg_match('/^[a-z]{6,}s$/D',$token) && !preg_match('/(?:ss|us|is)$/D',$token)) {
                $token=substr($token,0,-1);
            }
            $out[$token]=true;
        }
        return array_keys($out);
    }

    /** Count one semantic match per source term; synonyms never double the score. */
    private function topicMatches(array $source,array $target): array {
        $matches=array();
        $used=array();
        $groups=$this->synonymGroups();
        foreach ($source as $term) {
            $choices=array_values(array_unique(array_merge(array($term),$groups[$term]??array())));
            // A group of equivalent words represents one signal, not several.
            if (array_intersect($choices,$used)) { continue; }
            if (array_intersect($choices,$target)) {
                $matches[]=$term;
                $used=array_merge($used,$choices);
            }
        }
        return $matches;
    }

    private function topicSearchTerms(array $tokens): array {
        $terms=array_fill_keys($tokens,true);
        $groups=$this->synonymGroups();
        foreach ($tokens as $token) {
            foreach ($groups[$token]??array() as $term) { $terms[$term]=true; }
        }
        return array_slice(array_keys($terms),0,24);
    }

    private function productWeights(): array {
        $weights=array('category'=>60,'manufacturer'=>20,'attributes'=>18,'name'=>15,'code'=>20,'stock'=>4);
        foreach ($weights as $key=>$default) {
            $weights[$key]=$this->intSetting('codecart_relation_weight_'.$key,$default,0,100);
        }
        return $weights;
    }

    private function relevanceMode(): string {
        $mode=(string)$this->config->get('codecart_relation_relevance_mode');
        return in_array($mode,array('strict','balanced','extended'),true)?$mode:'balanced';
    }

    private function articleRecommendationScore(array $source, array $target, bool $manual, array $summary=array()): int {
        if ($manual) { return 100; }
        $shared = $this->topicMatches($source,$target);
        $score=0;
        $mode=$this->relevanceMode();
        $supportCount=count($this->topicMatches($source,$summary));
        if (count($shared)>=2 && ($mode!=='strict' || count($shared)>=3 || $supportCount>=2)) {
            $score=min(90,45+count($shared)*10+min(5,$supportCount*2));
        } elseif ($mode!=='strict' && count($shared)===1 && $supportCount>=2) {
            $score=58;
        } elseif ($mode==='extended' && count($shared)===0 && $supportCount>=3) {
            $score=52;
        } elseif ($mode!=='strict' && count($shared)===1 && mb_strlen((string)reset($shared),'UTF-8')>=10 && (count($source)===1 || $mode==='extended')) {
            $score=55;
        }
        return $score >= $this->intSetting('codecart_relation_min_score',45,35,90)?$score:0;
    }

    private function articleManualPredicates(string $type,int $id,string $target,int $store): array {
        if ($type==='latest') { return array(); }
        $key = $target==='article' ? 'article_id' : 'news_id';
        $links = $target==='article' ? array('article_related_product','product_related_article') : array('uni_news_product_related');
        $out = array();
        foreach ($links as $table) {
            if (!$this->tableExists($table)) { continue; }
            $rel = DB_PREFIX.$table;
            if ($type==='product') {
                $out[] = "EXISTS (SELECT 1 FROM ".$rel." r WHERE r.$key=b.$key AND r.product_id=".$id.")";
            } elseif ($type==='category' && $this->tableExists('product_to_category') && $this->tableExists('product_to_store')) {
                $out[] = "EXISTS (SELECT 1 FROM ".$rel." r JOIN ".DB_PREFIX."product_to_category pc ON pc.product_id=r.product_id JOIN ".DB_PREFIX."product p ON p.product_id=r.product_id AND p.status=1 AND p.date_available<=NOW() JOIN ".DB_PREFIX."product_to_store ps ON ps.product_id=p.product_id AND ps.store_id=".$store." WHERE r.$key=b.$key AND pc.category_id=".$id.")";
            } elseif (in_array($type,array('article','news'),true) && $this->tableExists('product_to_store')) {
                $sourceKey = $type==='article'?'article_id':'news_id';
                $sourceLinks = $type==='article'?array('article_related_product','product_related_article'):array('uni_news_product_related');
                foreach ($sourceLinks as $sourceTable) {
                    if (!$this->tableExists($sourceTable)) { continue; }
                    $out[] = "EXISTS (SELECT 1 FROM ".$rel." r JOIN ".DB_PREFIX.$sourceTable." sr ON sr.product_id=r.product_id JOIN ".DB_PREFIX."product p ON p.product_id=r.product_id AND p.status=1 AND p.date_available<=NOW() JOIN ".DB_PREFIX."product_to_store ps ON ps.product_id=p.product_id AND ps.store_id=".$store." WHERE r.$key=b.$key AND sr.$sourceKey=".$id.")";
                }
            }
        }
        // Related posts in the other blog can inherit a manually linked
        // product from a visible article in the archive's category.
        if (in_array($type,array('blog_category','news_category'),true)) {
            $native=$type==='blog_category';
            $srcKey=$native?'article_id':'news_id';
            $catKey=$native?'blog_category_id':'category_id';
            $srcBase=$native?'article':'uni_news_story';
            $map=$native?'article_to_blog_category':'uni_news_story_to_category';
            $lang=(int)$this->config->get('config_language_id');
            if ($this->tableExists($map) && $this->tableExists($srcBase) && $this->tableExists($srcBase.'_to_store') && $this->tableExists($srcBase.'_description') && $this->tableExists('product_to_store')) {
                $visible=$native?" AND a.date_available<=NOW()":"";
                if ($native && $this->config->get('config_noindex_status')) { $visible.=" AND a.noindex>0"; }
                foreach ($links as $table) {
                    if (!$this->tableExists($table)) { continue; }
                    foreach ($native?array('article_related_product','product_related_article'):array('uni_news_product_related') as $sourceTable) {
                        if (!$this->tableExists($sourceTable)) { continue; }
                        $out[]="EXISTS (SELECT 1 FROM ".DB_PREFIX.$table." r JOIN ".DB_PREFIX.$sourceTable." sr ON sr.product_id=r.product_id JOIN ".DB_PREFIX.$map." m ON m.$srcKey=sr.$srcKey JOIN ".DB_PREFIX.$srcBase." a ON a.$srcKey=sr.$srcKey AND a.status=1".$visible." JOIN ".DB_PREFIX.$srcBase."_to_store ast ON ast.$srcKey=a.$srcKey AND ast.store_id=".$store." JOIN ".DB_PREFIX.$srcBase."_description ad ON ad.$srcKey=a.$srcKey AND ad.language_id=".$lang." JOIN ".DB_PREFIX."product p ON p.product_id=r.product_id AND p.status=1 AND p.date_available<=NOW() JOIN ".DB_PREFIX."product_to_store ps ON ps.product_id=p.product_id AND ps.store_id=".$store." WHERE r.$key=b.$key AND m.$catKey=".$id.")";
                    }
                }
            }
        }
        if ($target==='article' && $type==='article' && $this->tableExists('article_related')) {
            $out[] = "EXISTS (SELECT 1 FROM ".DB_PREFIX."article_related r WHERE (r.article_id=".$id." AND r.related_id=b.article_id) OR (r.related_id=".$id." AND r.article_id=b.article_id))";
        }
        // Preserve the original native editorial inheritance on product pages.
        if ($target==='article' && $type==='product') {
            if ($this->tableExists('article_related_wb') && $this->tableExists('product_to_category')) {
                $categoryLink="pc.category_id=r.category_id";
                if ($this->tableExists('category_path')) {
                    $categoryLink="(".$categoryLink." OR EXISTS (SELECT 1 FROM ".DB_PREFIX."category_path cp WHERE cp.category_id=pc.category_id AND cp.path_id=r.category_id))";
                }
                $out[]="EXISTS (SELECT 1 FROM ".DB_PREFIX."article_related_wb r JOIN ".DB_PREFIX."product_to_category pc ON ".$categoryLink." WHERE r.article_id=b.article_id AND pc.product_id=".$id.")";
            }
            if ($this->tableExists('article_related_mn')) {
                $out[]="EXISTS (SELECT 1 FROM ".DB_PREFIX."article_related_mn r JOIN ".DB_PREFIX."product p ON p.manufacturer_id=r.manufacturer_id AND p.manufacturer_id>0 WHERE r.article_id=b.article_id AND p.product_id=".$id.")";
            }
        }
        if ($target==='article' && $type==='category' && $this->tableExists('article_related_wb')) {
            $out[] = "EXISTS (SELECT 1 FROM ".DB_PREFIX."article_related_wb r WHERE r.article_id=b.article_id AND r.category_id=".$id.")";
        }
        return $out;
    }

    /** Preserve existing callers and recognize only known storefront routes. */
    public function recommendedArticleCardsForRoute(array $request,int $limit): ?array {
        if (!$this->storefrontEnabled()) { return null; }
        $limit=min($limit,$this->intSetting('codecart_relation_article_limit',3,0,12));
        $route = (string)($request['route']??'');
        if ($route==='product/product') { return $this->recommendedArticleCards('product',(int)($request['product_id']??0),$limit); }
        if ($route==='product/category') {
            $parts = explode('_',(string)($request['path']??''));
            return $this->recommendedArticleCards('category',(int)end($parts),$limit);
        }
        if ($route==='blog/article') { return $this->recommendedArticleCards('article',(int)($request['article_id']??0),$limit); }
        if ($route==='information/uni_news_story') { return $this->recommendedArticleCards('news',(int)($request['news_id']??0),$limit); }
        if ($route==='blog/category' || ($route==='information/uni_news' && !empty($request['news_path']))) {
            $native=$route==='blog/category';
            $parts=explode('_',(string)($request[$native?'blog_category_id':'news_path']??''));
            return $this->recommendedArticleCards($native?'blog_category':'news_category',(int)end($parts),$limit);
        }
        return null;
    }


    /**
     * Contextual bestseller IDs. Null preserves the existing homepage/global
     * collection; an empty array deliberately suppresses unrelated fallbacks.
     */
    public function contextualBestsellerIds(array $request,int $limit=8,bool $allowGlobal=false): ?array {
        if (!$this->storefrontEnabled()) { return null; }
        $route=(string)($request['route']??'');
        $global=!in_array($route,array('product/category','product/product','product/manufacturer/info'),true);
        if ($global && !$allowGlobal) { return null; }
        if ($global) { $route='global'; }
        $limit=max(1,min(30,$limit));
        $store=(int)$this->config->get('config_store_id');
        $language=(int)$this->config->get('config_language_id');
        $scope='';
        $current=0;
        $id=0;
        if ($route==='product/category') {
            $parts=explode('_',(string)($request['path']??''));
            $id=(int)end($parts);
            if ($id<1) { return array(); }
            $scope=" AND EXISTS (SELECT 1 FROM ".DB_PREFIX."product_to_category pc JOIN ".DB_PREFIX."category_path cp ON cp.category_id=pc.category_id WHERE pc.product_id=p.product_id AND cp.path_id=".$id.")";
        } elseif ($route==='product/product') {
            $current=(int)($request['product_id']??0);
            if ($current<1) { return array(); }
            $id=$current;
            $scope=" AND p.product_id<>".$current." AND EXISTS (SELECT 1 FROM ".DB_PREFIX."product_to_category pc JOIN ".DB_PREFIX."product_to_category src ON src.category_id=pc.category_id AND src.product_id=".$current." WHERE pc.product_id=p.product_id)";
        } elseif (!$global) {
            $id=(int)($request['manufacturer_id']??0);
            if ($id<1) { return array(); }
            $scope=" AND p.manufacturer_id=".$id;
        }
        // Only configured paid/processing or completed states, not all nonzero states.
        $statuses=array_values(array_unique(array_filter(array_map('intval',array_merge((array)$this->config->get('config_processing_status'),(array)$this->config->get('config_complete_status'))),static function($id){return $id>0;})));
        if (!$statuses) { return array(); }
        sort($statuses,SORT_NUMERIC);
        $days=(int)$this->config->get('codecart_relation_sales_days');
        if (!in_array($days,array(0,30,90,365),true)) { $days=0; }
        $dateScope=$days>0?" AND o.date_added>=DATE_SUB(NOW(),INTERVAL ".$days." DAY)":"";
        $cacheKey=$this->mixedCacheKey('bestsellers',$route,$id,$limit,implode(',',$statuses).':'.$days);
        $cached=$this->readMixedCache($cacheKey);
        if ($cached!==null && $this->visibleCachedProducts($cached,$language,$store)) { return array_column($cached,'id'); }
        $visibility=$this->boolSetting('codecart_relation_in_stock_only',true)?" AND p.quantity>0":"";
        if ($this->config->get('config_noindex_status')) { $visibility.=" AND p.noindex>0"; }
        $q=$this->db->query("SELECT p.product_id,d.name,SUM(op.quantity) AS total FROM ".DB_PREFIX."order_product op JOIN `".DB_PREFIX."order` o ON o.order_id=op.order_id JOIN ".DB_PREFIX."product p ON p.product_id=op.product_id JOIN ".DB_PREFIX."product_description d ON d.product_id=p.product_id AND d.language_id=".$language." JOIN ".DB_PREFIX."product_to_store st ON st.product_id=p.product_id AND st.store_id=".$store." WHERE o.store_id=".$store." AND o.order_status_id IN (".implode(',',$statuses).") AND op.quantity>0 AND p.status=1 AND p.date_available<=NOW()".$visibility.$scope.$dateScope." GROUP BY p.product_id,d.name ORDER BY total DESC,p.product_id ASC LIMIT ".$limit);
        $rows=array();
        foreach ($q->rows as $row) { $rows[]=array('id'=>(int)$row['product_id'],'name'=>$row['name'],'manual'=>false); }
        $this->writeMixedCache($cacheKey,$rows);
        return array_column($rows,'id');
    }

    /** Optional scoped collections. Preserve each collection's meaning.
     * Specials are intentionally evaluated live (offer dates/customer group).
     * Null means the caller should use its original global collection.
     */
    public function contextualCollectionIds(string $kind,array $request,int $limit): ?array {
        if (!$this->storefrontEnabled() || !$this->boolSetting('codecart_relation_context_collections',false) || !in_array($kind,array('latest','popular','special'),true)) { return null; }
        $route=(string)($request['route']??'');
        $scope='';
        if ($route==='product/category') {
            $parts=explode('_',(string)($request['path']??''));
            $id=(int)end($parts);
            if ($id<1) { return array(); }
            $scope=" AND EXISTS (SELECT 1 FROM ".DB_PREFIX."product_to_category pc JOIN ".DB_PREFIX."category_path cp ON cp.category_id=pc.category_id WHERE pc.product_id=p.product_id AND cp.path_id=".$id.")";
        } elseif ($route==='product/product') {
            $id=(int)($request['product_id']??0);
            if ($id<1) { return array(); }
            $scope=" AND p.product_id<>".$id." AND EXISTS (SELECT 1 FROM ".DB_PREFIX."product_to_category pc JOIN ".DB_PREFIX."product_to_category src ON src.category_id=pc.category_id AND src.product_id=".$id." WHERE pc.product_id=p.product_id)";
        } elseif ($route==='product/manufacturer/info') {
            $id=(int)($request['manufacturer_id']??0);
            if ($id<1) { return array(); }
            $scope=" AND p.manufacturer_id=".$id;
        } else { return null; }
        $limit=max(1,min(30,$limit));
        $store=(int)$this->config->get('config_store_id');
        $language=(int)$this->config->get('config_language_id');
        $cacheKey=$kind==='special'?'':$this->mixedCacheKey('collection_'.$kind,$route,$id,$limit,'');
        $cached=$this->readMixedCache($cacheKey);
        if ($cached!==null && $this->visibleCachedProducts($cached,$language,$store)) { return array_column($cached,'id'); }
        $where="p.status=1 AND p.date_available<=NOW()".$scope;
        if ($this->boolSetting('codecart_relation_in_stock_only',true)) { $where.=" AND p.quantity>0"; }
        if ($this->config->get('config_noindex_status')) { $where.=" AND p.noindex>0"; }
        $order=$kind==='popular'?'p.viewed DESC,p.date_added DESC,p.product_id DESC':'p.date_added DESC,p.product_id DESC';
        if ($kind==='special') {
            if (!$this->tableExists('product_special')) { return array(); }
            $group=(int)$this->config->get('config_customer_group_id');
            $where.=" AND EXISTS (SELECT 1 FROM ".DB_PREFIX."product_special sp WHERE sp.product_id=p.product_id AND sp.customer_group_id=".$group." AND sp.date_start<NOW() AND (sp.date_end<'1000-01-01' OR sp.date_end>NOW()))";
            $order='p.sort_order ASC,p.product_id ASC';
        }
        $q=$this->db->query("SELECT p.product_id AS id,d.name FROM ".DB_PREFIX."product p JOIN ".DB_PREFIX."product_description d ON d.product_id=p.product_id AND d.language_id=".$language." JOIN ".DB_PREFIX."product_to_store st ON st.product_id=p.product_id AND st.store_id=".$store." WHERE ".$where." ORDER BY ".$order." LIMIT ".$limit);
        $this->writeMixedCache($cacheKey,$q->rows);
        return array_map('intval',array_column($q->rows,'id'));
    }

    /** Explicitly verified, directional accessory links only. Similarity and
     * shared attributes alone are never evidence of physical compatibility. */
    public function compatibleAccessoryIds(int $productId,int $limit=6): array {
        if (!$this->storefrontEnabled() || $productId<1 || !$this->tableExists('codecart_relation')) { return array(); }
        $limit=max(1,min(24,$limit));
        $language=(int)$this->config->get('config_language_id');
        $store=(int)$this->config->get('config_store_id');
        $where=$this->boolSetting('codecart_relation_in_stock_only',true)?" AND p.quantity>0":"";
        if ($this->config->get('config_noindex_status')) { $where.=" AND p.noindex>0"; }
        $q=$this->db->query("SELECT p.product_id,MAX(r.score) AS score FROM ".DB_PREFIX."codecart_relation r JOIN ".DB_PREFIX."product p ON p.product_id=r.target_id JOIN ".DB_PREFIX."product_description d ON d.product_id=p.product_id AND d.language_id=".$language." JOIN ".DB_PREFIX."product_to_store st ON st.product_id=p.product_id AND st.store_id=".$store." WHERE r.source_type='product' AND r.target_type='product' AND r.source_id=".$productId." AND r.target_id<>".$productId." AND r.relation_type='accessory' AND r.origin='module' AND r.status=1 AND p.status=1 AND p.date_available<=NOW()".$where." GROUP BY p.product_id ORDER BY score DESC,p.product_id ASC LIMIT ".$limit);
        return array_map('intval',array_column($q->rows,'product_id'));
    }

    /** Administrator-confirmed compatibility; never changes legacy analogues. */
    public function setConfirmedAccessory(int $sourceId,int $targetId,bool $enabled): bool {
        if (!$this->enabled() || $sourceId<1 || $targetId<1 || $sourceId===$targetId || !$this->tableExists('codecart_relation')) { return false; }
        if (!$enabled) {
            $this->db->query("DELETE FROM ".DB_PREFIX."codecart_relation WHERE source_type='product' AND target_type='product' AND source_id=".$sourceId." AND target_id=".$targetId." AND relation_type='accessory' AND origin='module'");
        } else {
            $q=$this->db->query("SELECT COUNT(*) AS total FROM ".DB_PREFIX."product WHERE product_id IN (".$sourceId.",".$targetId.")");
            if ((int)$q->row['total']!==2) { return false; }
            $this->upsertRelation('product',$sourceId,'product',$targetId,'accessory','module',100,'confirmed_accessory');
        }
        self::invalidateEntityCache($this->registry,'product',$sourceId);
        return true;
    }

    private function intSetting(string $key, int $default, int $min, int $max): int {
        $value = $this->config->get($key);
        if ($value === null || $value === '') { return $default; }
        return max($min, min($max, (int)$value));
    }

    private function boolSetting(string $key, bool $default): bool {
        $value = $this->config->get($key);
        if ($value === null || $value === '') { return $default; }
        return (bool)$value;
    }

    private function tableExists(string $table): bool {
        if (array_key_exists($table, $this->tableExistsCache)) { return $this->tableExistsCache[$table]; }
        $query = $this->db->query("SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='" . $this->db->escape(DB_PREFIX . $table) . "' LIMIT 1");
        $this->tableExistsCache[$table] = (bool)$query->num_rows;
        return $this->tableExistsCache[$table];
    }
}
