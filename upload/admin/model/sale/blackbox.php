<?php
declare(strict_types=1);

use CodeCart\Integration\BlackBoxClient;

/**
 * Shared per-phone cache for the default store configuration.
 * Cache entries contain no raw provider response, names or phone numbers.
 * Install is invoked only by the authorized settings save, not by order lists.
 */
class ModelSaleBlackbox extends Model {
    public function install(): void {
        $this->db->query("CREATE TABLE IF NOT EXISTS \x60" . DB_PREFIX . "blackbox_check\x60 (
            \x60phone_key\x60 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            \x60state\x60 VARCHAR(16) NOT NULL,
            \x60complaints\x60 INT UNSIGNED NULL,
            \x60checked_at\x60 DATETIME NOT NULL,
            PRIMARY KEY (\x60phone_key\x60), KEY \x60checked_at\x60 (\x60checked_at\x60)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    private function key(string $phone): ?string {
        require_once DIR_SYSTEM . 'library/codecart/blackbox_client.php';
        $normalized = BlackBoxClient::normalize($phone);
        $secret = (string)$this->config->get('config_blackbox_cache_secret');
        return $normalized !== null && strlen($secret) >= 32 ? hash_hmac('sha256', $normalized, $secret) : null;
    }

    public function enabled(): bool {
        return (bool)$this->config->get('config_blackbox_status')
            && trim((string)$this->config->get('config_blackbox_api_key')) !== ''
            && strlen((string)$this->config->get('config_blackbox_cache_secret')) >= 32;
    }

    /** One query for the entire visible page; no external calls or per-order queries. */
    public function cached(array $orders): array {
        if (!$this->enabled()) {
            return [];
        }
        $keys = [];
        foreach ($orders as $order) {
            $key = $this->key((string)($order['telephone'] ?? ''));
            if ($key !== null) {
                $keys[(int)$order['order_id']] = $key;
            }
        }
        if (!$keys) {
            return [];
        }
        $values = implode(',', array_map(static fn(string $key): string => "'" . $key . "'", array_unique($keys)));
        $rows = [];
        $ttl = max(1, min(30, (int)($this->config->get('config_blackbox_cache_days') ?: 7)));
        try {
            $query = $this->db->query("SELECT phone_key,state,complaints,checked_at, checked_at < DATE_SUB(NOW(), INTERVAL " . $ttl . " DAY) AS stale FROM \x60" . DB_PREFIX . "blackbox_check\x60 WHERE phone_key IN (" . $values . ")");
            foreach ($query->rows as $row) {
                $rows[$row['phone_key']] = $row;
            }
        } catch (\Throwable $e) {
            // A missing migration or unavailable cache must not break order processing.
            return [];
        }
        $result = [];
        foreach ($keys as $id => $key) {
            if (isset($rows[$key])) {
                $row = $rows[$key];
                $result[$id] = ['state' => (int)$row['stale'] ? 'stale' : $row['state'],
                    'count' => $row['complaints'] === null ? null : (int)$row['complaints'],
                    'checked_at' => $row['checked_at']];
            }
        }
        return $result;
    }

    /** Only authorized admin actions may call this method in the initial integration. */
    public function check(array $order, bool $force = false): array {
        $unknown = ['state' => 'unknown', 'count' => null, 'checked_at' => null];
        if (!$this->enabled()) {
            return $unknown;
        }
        $phone = (string)($order['telephone'] ?? '');
        $key = $this->key($phone);
        if ($key === null) {
            return ['state' => 'invalid', 'count' => null, 'checked_at' => null];
        }
        $id = (int)$order['order_id'];
        $cached = $this->cached([$order])[$id] ?? $unknown;
        if (!$force && $cached['checked_at'] !== null && $cached['state'] !== 'stale') {
            return $cached;
        }
        // Only one lookup per phone at a time; repeated orders share the same result.
        $lock = 'bb:' . substr($key, 0, 60);
        $locked = $this->db->query("SELECT GET_LOCK('" . $lock . "',0) AS acquired");
        if ((int)($locked->row['acquired'] ?? 0) !== 1) {
            return ['state' => 'pending', 'count' => null, 'checked_at' => null];
        }
        try {
            $cached = $this->cached([$order])[$id] ?? $unknown;
            if (!$force && $cached['checked_at'] !== null && $cached['state'] !== 'stale') {
                return $cached;
            }
            $client = new BlackBoxClient((string)$this->config->get('config_blackbox_api_key'));
            $result = $client->lookup($phone);
            $state = $this->db->escape($result['state']);
            $count = $result['count'] === null ? 'NULL' : (string)(int)$result['count'];
            $this->db->query("INSERT INTO \x60" . DB_PREFIX . "blackbox_check\x60 SET phone_key='" . $key . "',state='" . $state . "',complaints=" . $count . ",checked_at=NOW() ON DUPLICATE KEY UPDATE state=VALUES(state),complaints=VALUES(complaints),checked_at=NOW()");
            return $this->cached([$order])[$id] ?? $unknown;
        } finally {
            $this->db->query("SELECT RELEASE_LOCK('" . $lock . "')");
        }
    }
}
