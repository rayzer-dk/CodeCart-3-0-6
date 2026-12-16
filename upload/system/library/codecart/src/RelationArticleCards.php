<?php
namespace CodeCart\Core;

/**
 * Contextual article cards for both native and UniShop2 blogs.
 * No global-popularity fallback, no writes on storefront requests.
 */
final class RelationArticleCards {
    private $db;
    private $config;
    private $tables = array();
    private $language;
    private $store;

    public function __construct($db, $config) {
        $this->db = $db;
        $this->config = $config;
        $this->language = (int)$config->get('config_language_id');
        $this->store = (int)$config->get('config_store_id');
    }

    private function table(string $name): string {
        return chr(96) . DB_PREFIX . $name . chr(96);
    }

    private function exists(string $name): bool {
        if (!array_key_exists($name, $this->tables)) {
            $r = $this->db->query("SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='" . $this->db->escape(DB_PREFIX . $name) . "' LIMIT 1");
            $this->tables[$name] = (bool)$r->num_rows;
        }
        return $this->tables[$name];
    }

    private function ids(string $table, string $source, int $id, string $target): array {
        if ($id < 1 || !$this->exists($table)) { return array(); }
        $r = $this->db->query("SELECT DISTINCT " . $target . " AS id FROM " . $this->table($table) . " WHERE " . $source . "=" . $id . " ORDER BY " . $target . " LIMIT 100");
        return array_values(array_unique(array_filter(array_map(static function ($row) { return (int)$row['id']; }, $r->rows))));
    }

    /** Source types are explicitly separated; identical IDs in both blogs are not identical pages. */
    public static function context(array $request): array {
        $route = (string)($request['route'] ?? '');
        if ($route === 'product/product') { return array('product', (int)($request['product_id'] ?? 0)); }
        if ($route === 'product/category') {
            $parts = explode('_', (string)($request['path'] ?? ''));
            return array('category', (int)end($parts));
        }
        if ($route === 'product/manufacturer/info') { return array('manufacturer', (int)($request['manufacturer_id'] ?? 0)); }
        if ($route === 'blog/article') { return array('article', (int)($request['article_id'] ?? 0)); }
        if ($route === 'information/uni_news_story') { return array('uni_news', (int)($request['news_id'] ?? 0)); }
        return array('', 0);
    }

    public static function tokens(string $name): array {
        $name = mb_strtolower(html_entity_decode(strip_tags($name), ENT_QUOTES, 'UTF-8'), 'UTF-8');
        $stop = array_fill_keys(explode(' ', 'для про при або від під над між через його якому яких якщо коли який яка яке якому можна потрібно правильно вибрати обрати купити купувати кращий найкращий товар товари обладнання використання застосування поради огляд види різних основні особливості принцип роботи система системи допомогою вибір такий також технический технические какой какие когда как выбрать купить оборудование использование применение советы обзор основные особенности принцип работы система системы помощь лучшие лучший товар товары with from what when where which about using choose buying buy best guide tips types different equipment product products system systems use used work works their your have will more most need needs how why the and for and of to new professional effective quality правильно робити зробити зробіть ефективний ефективно ефективні якісні'), true);
        $out = array();
        foreach ((array)preg_split('/[^\p{L}\p{N}]+/u', $name, -1, PREG_SPLIT_NO_EMPTY) as $word) {
            if (isset($stop[$word]) || mb_strlen($word, 'UTF-8') < 4 || !preg_match('/\p{L}/u', $word)) { continue; }
            // Conservative prefix for long inflected nouns; never stem short words.
            $key = mb_strlen($word, 'UTF-8') >= 8 ? mb_substr($word, 0, 7, 'UTF-8') : $word;
            $out[$key] = true;
        }
        return array_slice(array_keys($out), 0, 12);
    }

    public static function score(array $source, array $candidate): int {
        $shared = array_values(array_intersect($source, $candidate));
        if (count($shared) >= 2) { return min(95, 60 + count($shared) * 8); }
        // A single short/common overlap must not generate a recommendation.
        if (count($shared) === 1 && count($source) === 1 && mb_strlen($shared[0], 'UTF-8') >= 7) { return 65; }
        return 0;
    }

    private function definition(string $type): array {
        if ($type === 'article') { return array('article','article_description','article_to_store','article_id'); }
        if ($type === 'uni_news') { return array('uni_news_story','uni_news_story_description','uni_news_story_to_store','news_id'); }
        if ($type === 'product') { return array('product','product_description','product_to_store','product_id'); }
        if ($type === 'category') { return array('category','category_description','category_to_store','category_id'); }
        return array();
    }

    private function from(string $type): string {
        $def = $this->definition($type);
        if (!$def) { return ''; }
        foreach (array_slice($def, 0, 3) as $table) {
            if (!$this->exists($table)) { return ''; }
        }
        list($entity,$description,$store,$id) = $def;
        $sql = " FROM " . $this->table($entity) . " e INNER JOIN " . $this->table($description) . " d ON d." . $id . "=e." . $id . " AND d.language_id=" . $this->language . " INNER JOIN " . $this->table($store) . " s ON s." . $id . "=e." . $id . " AND s.store_id=" . $this->store . " WHERE e.status=1";
        if (in_array($type, array('article','product'), true)) { $sql .= " AND e.date_available<=NOW()"; }
        // ocStore/CodeCart historical flag: 1 = indexable; only active if noindex setting is enabled.
        if ($type === 'article' && $this->config->get('config_noindex_status')) { $sql .= " AND e.noindex>0"; }
        if ($type === 'uni_news') { $sql .= " AND e.date_added<=NOW()"; }
        return $sql;
    }

    private function sourceName(string $type, int $id): string {
        if ($type === 'manufacturer') {
            if (!$this->exists('manufacturer') || !$this->exists('manufacturer_to_store')) { return ''; }
            $r = $this->db->query("SELECT m.name FROM " . $this->table('manufacturer') . " m INNER JOIN " . $this->table('manufacturer_to_store') . " s ON s.manufacturer_id=m.manufacturer_id AND s.store_id=" . $this->store . " WHERE m.manufacturer_id=" . $id . " LIMIT 1");
        } else {
            $from = $this->from($type);
            if ($from === '') { return ''; }
            $def = $this->definition($type);
            $r = $this->db->query("SELECT d.name" . $from . " AND e." . $def[3] . "=" . $id . " LIMIT 1");
        }
        return $r->num_rows ? (string)$r->row['name'] : '';
    }

    private function manual(string $type, int $id, string $target): array {
        if ($target === 'article') {
            if ($type === 'product') {
                return array_values(array_unique(array_merge($this->ids('article_related_product','product_id',$id,'article_id'), $this->ids('product_related_article','product_id',$id,'article_id'))));
            }
            if ($type === 'category') { return $this->ids('article_related_wb','category_id',$id,'article_id'); }
            if ($type === 'manufacturer') { return $this->ids('article_related_mn','manufacturer_id',$id,'article_id'); }
            if ($type === 'article') { return array_values(array_unique(array_merge($this->ids('article_related','article_id',$id,'related_id'), $this->ids('article_related','related_id',$id,'article_id')))); }
        }
        if ($target === 'uni_news' && $type === 'product') { return $this->ids('uni_news_product_related','product_id',$id,'news_id'); }
        return array();
    }

    public function cards(string $type, int $id, int $limit): array {
        $limit = max(1, min(30, $limit));
        if ($id < 1 || !in_array($type, array('product','category','manufacturer','article','uni_news'), true)) { return array(); }
        $name = $this->sourceName($type, $id);
        if ($name === '') { return array(); }
        $tokens = self::tokens($name);
        $ranked = array();
        foreach (array('article','uni_news') as $target) {
            $from = $this->from($target);
            if ($from === '') { continue; }
            $def = $this->definition($target);
            $key = $def[3];
            $manual = $this->manual($type,$id,$target);
            $clauses = array();
            $manualSql = $manual ? "e." . $key . " IN (" . implode(',', $manual) . ")" : '0';
            if ($manual) { $clauses[] = $manualSql; }
            foreach (array_slice($tokens, 0, 8) as $token) {
                $clauses[] = "d.name LIKE '%" . $this->db->escape($token) . "%'";
            }
            if (!$clauses) { continue; }
            $sql = "SELECT e." . $key . " AS id,d.name,e.date_added,(" . $manualSql . ") AS manual" . $from . " AND (" . implode(' OR ', $clauses) . ")";
            if ($target === $type) { $sql .= " AND e." . $key . "<>" . $id; }
            $sql .= " ORDER BY manual DESC,e.date_added DESC,e." . $key . " ASC LIMIT 150";
            $rows = $this->db->query($sql)->rows;
            foreach ($rows as $row) {
                $score = !empty($row['manual']) ? 100 : self::score($tokens,self::tokens((string)$row['name']));
                if (!$score) { continue; }
                $ranked[] = array('source'=>$target,'id'=>(int)$row['id'],'name'=>(string)$row['name'],'score'=>$score);
            }
        }
        usort($ranked, static function ($a,$b) { return ($b['score'] <=> $a['score']) ?: (strcmp($a['source'],$b['source']) ?: ($a['id'] <=> $b['id'])); });
        $out = array(); $titles = array();
        foreach ($ranked as $row) {
            $title = mb_strtolower(trim(html_entity_decode(strip_tags($row['name']), ENT_QUOTES, 'UTF-8')), 'UTF-8');
            if ($title === '' || isset($titles[$title])) { continue; }
            $def = $this->definition($row['source']);
            $q = $this->db->query("SELECT e." . $def[3] . " AS article_id,d.name,d.description,e.image,e.date_added,e.viewed" . $this->from($row['source']) . " AND e." . $def[3] . "=" . $row['id'] . " LIMIT 1");
            if (!$q->num_rows) { continue; }
            $card = $q->row;
            $card['relation_source'] = $row['source'];
            $card['rating'] = 0;
            $card['reviews'] = 0;
            $out[] = $card;
            $titles[$title] = true;
            if (count($out) >= $limit) { break; }
        }
        return $out;
    }

    /** Explicit article-to-product relations are read in both directions. */
    public function linkedProductIds(string $type, int $id): array {
        if ($type === 'article') { return array_values(array_unique(array_merge($this->ids('article_related_product','article_id',$id,'product_id'),$this->ids('product_related_article','article_id',$id,'product_id')))); }
        if ($type === 'uni_news') { return $this->ids('uni_news_product_related','news_id',$id,'product_id'); }
        return array();
    }
}
