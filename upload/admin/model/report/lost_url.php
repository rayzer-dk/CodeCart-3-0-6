<?php
class ModelReportLostUrl extends Model {
    private function table(): string { return '`' . DB_PREFIX . 'codecart_lost_url`'; }

    /** Import reviewed URLs from an external report, without inventing traffic or creating redirects. */
    public function importAddresses(int $store, int $language, string $base, string $raw, string $prefix = ''): array {
        if (strlen($raw) > 250000 || $language < 1 || !parse_url($base, PHP_URL_HOST)) {
            throw new \InvalidArgumentException('Invalid import');
        }
        $lines = preg_split('/\r\n|\r|\n/', preg_replace('/^\xEF\xBB\xBF/', '', $raw));
        $delimiter = null;
        foreach ([',',';',"\t"] as $sep) {
            $columns = str_getcsv((string)($lines[0] ?? ''),$sep,'"','');
            if (count($columns)>1 && in_array(mb_strtolower(trim($columns[0]),'UTF-8'),['url','address','адрес','адреса','адрес url'],true)) { $delimiter=$sep; array_shift($lines); break; }
        }
        if (count($lines) > 1001) { throw new \InvalidArgumentException('Too many addresses'); }
        $host = strtolower((string)parse_url($base, PHP_URL_HOST));
        $basePath = rtrim((string)parse_url($base, PHP_URL_PATH), '/');
        $added = $skipped = 0;
        $lock = 'cc_lost_url_' . $store;
        $q = $this->db->query("SELECT GET_LOCK('" . $this->db->escape($lock) . "',0) AS acquired");
        if (empty($q->row['acquired'])) { throw new \RuntimeException('Import busy'); }
        try {
            $count = (int)$this->db->query('SELECT COUNT(*) AS total FROM ' . $this->table() . ' WHERE store_id=' . $store)->row['total'];
            foreach ($lines as $line) {
                $line = trim($delimiter === null ? $line : (string)(str_getcsv($line,$delimiter,'"','')[0] ?? ''));
                if ($line === '' || in_array(strtolower($line), ['url','address','адрес','адреса'], true)) { continue; }
                // Plain text or a CSV column copied from an external report; no network requests.
                if (isset($line[0]) && $line[0] === '"' && substr($line,-1) === '"') { $line = substr($line,1,-1); }
                $parts = parse_url($line);
                if (!$parts || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) { $skipped++; continue; }
                if (isset($parts['host']) && (strtolower($parts['host']) !== $host || !in_array(strtolower($parts['scheme'] ?? ''), ['http','https'], true))) { $skipped++; continue; }
                if (!isset($parts['host']) && isset($parts['scheme'])) { $skipped++; continue; }
                $path = $parts['path'] ?? '';
                if ($path === '' || $path[0] !== '/' || strpos($path,'//') === 0 || ($basePath !== '' && strpos($path,$basePath.'/') !== 0)) { $skipped++; continue; }
                $uri = $path . (isset($parts['query']) ? '?' . $parts['query'] : '');
                $item = \CodeCart\Core\LostUrlMonitor::candidate(['REQUEST_METHOD'=>'GET','REQUEST_URI'=>$uri,'HTTP_USER_AGENT'=>'Mozilla/5.0'], [], $base, $prefix);
                if (!$item) { $skipped++; continue; }
                $hash = hash('sha256', $language . '|' . $item['url']);
                $existing = $this->db->query("SELECT lost_url_id,kind FROM " . $this->table() . " WHERE store_id=" . $store . " AND url_key='" . $this->db->escape($hash) . "' LIMIT 1");
                if ($existing->num_rows) {
                    if ($existing->row['kind'] === 'unknown') {
                        $this->db->query("UPDATE " . $this->table() . " SET kind='imported' WHERE lost_url_id=" . (int)$existing->row['lost_url_id']);
                    }
                    $skipped++; continue;
                }
                if ($count >= 5000) { $skipped++; continue; }
                $this->db->query("INSERT INTO " . $this->table() . " SET store_id=" . $store . ", language_id=" . $language . ", url_key='" . $this->db->escape($hash) . "', url='" . $this->db->escape($item['url']) . "', slug='" . $this->db->escape($item['slug']) . "', kind='imported', browser_hits=0, bot_hits=0, referred_hits=0, referer='', status='new', first_seen=NOW(), last_seen=NOW() ON DUPLICATE KEY UPDATE lost_url_id=lost_url_id");
                if ($this->db->countAffected() === 1) { $added++; $count++; } else { $skipped++; }
            }
        } finally { $this->db->query("SELECT RELEASE_LOCK('" . $this->db->escape($lock) . "')"); }
        return ['added'=>$added,'skipped'=>$skipped];
    }

    /** Explicit admin cleanup, scoped to one store; fixed records and all redirect rules survive. */
    public function deleteTechnical(int $store): int {
        $rows = $this->db->query('SELECT lost_url_id,url FROM ' . $this->table() . " WHERE store_id=" . $store . " AND status IN ('new','ignored') ORDER BY lost_url_id LIMIT 5000")->rows;
        $ids = [];
        foreach ($rows as $row) {
            if (\CodeCart\Core\LostUrlMonitor::technicalPath((string)parse_url($row['url'], PHP_URL_PATH))) { $ids[] = (int)$row['lost_url_id']; }
        }
        $removed = 0;
        foreach (array_chunk($ids,200) as $chunk) {
            $this->db->query('DELETE FROM ' . $this->table() . ' WHERE store_id=' . $store . " AND status IN ('new','ignored') AND lost_url_id IN (" . implode(',', $chunk) . ")");
            $removed += (int)$this->db->countAffected();
        }
        return $removed;
    }

    public function getEntry(int $id): array {
        return $this->db->query('SELECT * FROM ' . $this->table() . ' WHERE lost_url_id=' . $id)->row;
    }

    private function where(array $filter): string {
        $where = ' WHERE store_id=' . (int)$filter['store_id'];
        $view = $filter['view'] ?? 'attention';
        if ($view === 'attention') { $where .= " AND status='new' AND (kind IN ('product','article','content','imported') OR referred_hits>0)"; }
        elseif ($view === 'doubtful') { $where .= " AND status='new' AND kind='unknown' AND referred_hits=0"; }
        elseif ($view === 'ignored' || $view === 'fixed') { $where .= " AND status='" . $view . "'"; }
        if (!empty($filter['search'])) {
            $search = str_replace(array('!', '%', '_'), array('!!', '!%', '!_'), $filter['search']);
            $where .= " AND url LIKE '%" . $this->db->escape($search) . "%' ESCAPE '!'";
        }
        return $where;
    }

    public function getEntries(array $filter): array {
        $sort = in_array($filter['sort'], array('browser_hits', 'last_seen', 'url'), true) ? $filter['sort'] : 'browser_hits';
        $order = ($filter['order'] ?? '') === 'ASC' ? 'ASC' : 'DESC';
        return $this->db->query('SELECT * FROM ' . $this->table() . $this->where($filter) . ' ORDER BY `' . $sort . '` ' . $order . ', lost_url_id DESC LIMIT ' . max(0, (int)$filter['start']) . ',25')->rows;
    }

    public function getTotal(array $filter): int {
        return (int)$this->db->query('SELECT COUNT(*) AS total FROM ' . $this->table() . $this->where($filter))->row['total'];
    }

    public function setStatus(int $id, string $status): void {
        if (!in_array($status, array('new', 'ignored'), true)) { return; }
        $this->db->query('UPDATE ' . $this->table() . " SET status='" . $status . "' WHERE lost_url_id=" . $id);
    }

    public function saveRedirect(int $id, string $target): string {
        $row = $this->getEntry($id);
        $path = $row ? \CodeCart\Core\LostUrlMonitor::redirectPath($row['url']) : null;
        if ($path === null || !\CodeCart\Core\LostUrlMonitor::validSlug($target)) { return 'error_slug'; }
        $scope = 'store_id=' . (int)$row['store_id'] . ' AND language_id=' . (int)$row['language_id'];
        $old = $this->db->escape($path); $new = $this->db->escape($target);
        $store=(int)$row['store_id']; $language=(int)$row['language_id'];
        $base=$store ? (string)($this->db->query("SELECT url FROM ".DB_PREFIX."store WHERE store_id=".$store)->row['url'] ?? '') : (defined('HTTP_CATALOG') ? (string)HTTP_CATALOG : (string)$this->config->get('config_url'));
        $basePath=rtrim((string)parse_url($base,PHP_URL_PATH),'/');
        $lang=$this->db->query("SELECT url_prefix FROM ".DB_PREFIX."language WHERE language_id=".$language)->row;
        $prefix=trim((string)($lang['url_prefix'] ?? ''),'/');
        $root=$basePath.'/';
        if ($prefix!=='' && preg_match('/^[a-z][a-z0-9-]{0,15}$/D',$prefix) && strpos($path,$root.$prefix.'/')===0) { $root.=$prefix.'/'; }
        $targetPath=$root.$target;
        // A missing nested URL may legitimately point to a flat URL with the same leaf.
        if ($path===$targetPath) { return 'error_slug'; }
        $destination = $this->db->query("SELECT query FROM " . DB_PREFIX . "seo_url WHERE " . $scope . " AND keyword='" . $new . "' LIMIT 2");
        if ($destination->num_rows !== 1 || !preg_match('/^(?:product_id|category_id|manufacturer_id|information_id|article_id|news_id|uni_news_id)=\d+$/D', $destination->row['query'])) { return 'error_target'; }
        // Chain checks use the exact destination path, not another category's leaf.
        $chain="(old_slug='".$new."' OR BINARY old_slug='".$this->db->escape($targetPath)."')";
        $sourceLeaf=substr($path,strlen($root));
        if (strpos($path,$root)===0 && \CodeCart\Core\LostUrlMonitor::validSlug($sourceLeaf)) { $chain.=" OR new_slug='".$this->db->escape($sourceLeaf)."'"; }
        if ($this->db->query("SELECT redirect_id FROM ".DB_PREFIX."codecart_lost_url_redirect WHERE ".$scope." AND (".$chain.") LIMIT 1")->num_rows) { return 'error_chain'; }
        // The historical index is case-insensitive; never silently replace a differently-cased exact path.
        if ($this->db->query("SELECT redirect_id FROM ".DB_PREFIX."codecart_lost_url_redirect WHERE ".$scope." AND old_slug='".$old."' AND BINARY old_slug<>'".$old."' LIMIT 1")->num_rows) { return 'error_source'; }
        $this->db->beginTransaction();
        try {
            $this->db->query("INSERT INTO " . DB_PREFIX . "codecart_lost_url_redirect SET " . str_replace(' AND ', ', ', $scope) . ", old_slug='" . $old . "', new_slug='" . $new . "', date_modified=NOW() ON DUPLICATE KEY UPDATE new_slug=VALUES(new_slug), date_modified=NOW()");
            $this->db->query('UPDATE ' . $this->table() . " SET status='fixed' WHERE lost_url_id=" . $id);
            $this->db->commit();
        } catch (\Throwable $e) { $this->db->rollback(); throw $e; }
        return '';
    }

    public function getRedirects(int $store, int $start = 0): array {
        return $this->db->query("SELECT * FROM `" . DB_PREFIX . "codecart_lost_url_redirect` WHERE store_id=" . $store . ' ORDER BY date_modified DESC, redirect_id DESC LIMIT ' . max(0, $start) . ',25')->rows;
    }

    public function getRedirectTotal(int $store): int {
        return (int)$this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "codecart_lost_url_redirect` WHERE store_id=" . $store)->row['total'];
    }

    public function deleteRedirect(int $id): void {
        $table = '`' . DB_PREFIX . 'codecart_lost_url_redirect`';
        $row = $this->db->query('SELECT * FROM ' . $table . ' WHERE redirect_id=' . $id)->row;
        if (!$row) { return; }
        $this->db->query('DELETE FROM ' . $table . ' WHERE redirect_id=' . $id);
        if (strpos($row['old_slug'],'/') === 0) {
            $records = $this->db->query('SELECT lost_url_id,url FROM ' . $this->table() . " WHERE status='fixed' AND store_id=" . (int)$row['store_id'] . ' AND language_id=' . (int)$row['language_id'] . ' LIMIT 5000')->rows;
            foreach ($records as $record) {
                if (\CodeCart\Core\LostUrlMonitor::redirectPath($record['url']) === $row['old_slug']) { $this->db->query('UPDATE ' . $this->table() . " SET status='new' WHERE lost_url_id=" . (int)$record['lost_url_id']); }
            }
            return;
        }
        $this->db->query('UPDATE ' . $this->table() . " SET status='new' WHERE status='fixed' AND store_id=" . (int)$row['store_id'] . ' AND language_id=' . (int)$row['language_id'] . " AND slug='" . $this->db->escape($row['old_slug']) . "'");
    }
}
