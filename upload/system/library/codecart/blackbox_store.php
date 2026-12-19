<?php
declare(strict_types=1);

namespace CodeCart\Integration;

require_once __DIR__ . '/blackbox_client.php';

/**
 * Shared per-phone cache for the default store configuration.
 * Cache stores a bounded allowlisted complaint summary; no raw provider response or structured personal identifiers.
 * Install is invoked only by the authorized settings save, not by order lists.
 */
class BlackBoxStore extends \Model {
    public function install(): void {
        $this->db->query("CREATE TABLE IF NOT EXISTS \x60" . DB_PREFIX . "blackbox_check\x60 (
            \x60phone_key\x60 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            \x60state\x60 VARCHAR(16) NOT NULL,
            \x60complaints\x60 INT UNSIGNED NULL,
            \x60checked_at\x60 DATETIME NOT NULL,
            PRIMARY KEY (\x60phone_key\x60), KEY \x60checked_at\x60 (\x60checked_at\x60)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->db->query("CREATE TABLE IF NOT EXISTS \x60" . DB_PREFIX . "blackbox_report\x60 (
            report_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            order_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NOT NULL,
            state VARCHAR(16) NOT NULL, created_at DATETIME NOT NULL,
            PRIMARY KEY (report_key), KEY order_id (order_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->db->query("CREATE TABLE IF NOT EXISTS \x60" . DB_PREFIX . "blackbox_worker\x60 (
            worker_id TINYINT UNSIGNED NOT NULL, modified_at DATETIME NOT NULL,
            order_id INT UNSIGNED NOT NULL DEFAULT 0, PRIMARY KEY(worker_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->ensureDetailsSchema();
    }

    /** Add optional cache metadata on existing installations, without destructive migration. */
    private function ensureDetailsSchema(): void {
        $table = "\x60" . DB_PREFIX . "blackbox_check\x60";
        if (!$this->db->query("SHOW COLUMNS FROM " . $table . " LIKE 'details_json'")->num_rows) {
            try {
                $this->db->query("ALTER TABLE " . $table . " ADD COLUMN details_json TEXT NULL");
            } catch (\Throwable $e) {
                if (!$this->db->query("SHOW COLUMNS FROM " . $table . " LIKE 'details_json'")->num_rows) { throw $e; }
            }
        }
    }

    /** Existing order history is checked only on explicit request. */
    public function resetAutomaticCursor(): void {
        $this->db->query("INSERT INTO \x60" . DB_PREFIX . "blackbox_worker\x60 SET worker_id=1,modified_at=NOW(),order_id=0 ON DUPLICATE KEY UPDATE modified_at=NOW(),order_id=0");
    }

    /** Scan bounded batches of placed orders changed since activation. */
    public function runAutomatic(): array {
        if (!$this->enabled() || !$this->config->get('config_blackbox_auto')) {
            return ['status' => 'skipped', 'processed' => 0, 'failed' => 0];
        }
        $worker = "\x60" . DB_PREFIX . "blackbox_worker\x60";
        $cursor = $this->db->query("SELECT modified_at,order_id FROM " . $worker . " WHERE worker_id=1")->row;
        if (!$cursor) {
            $this->resetAutomaticCursor();
            return ['status' => 'ok', 'processed' => 0, 'failed' => 0];
        }
        $date = $this->db->escape($cursor['modified_at']);
        $id = (int)$cursor['order_id'];
        // A short lag prevents advancing past concurrent writes in the same DB second.
        $query = $this->db->query("SELECT order_id,telephone,date_modified FROM \x60" . DB_PREFIX . "order\x60 WHERE order_status_id>0 AND date_modified < DATE_SUB(NOW(),INTERVAL 10 SECOND) AND (date_modified > '" . $date . "' OR (date_modified='" . $date . "' AND order_id>" . $id . ")) ORDER BY date_modified ASC,order_id ASC LIMIT 10");
        $processed = 0;
        $started = microtime(true);
        foreach ($query->rows as $order) {
            if (microtime(true) - $started > 12) {
                break;
            }
            $result = $this->check($order);
            if ($result['state'] === 'error' || $result['state'] === 'pending') {
                return ['status' => 'error', 'processed' => $processed, 'failed' => 1];
            }
            $this->db->query("UPDATE " . $worker . " SET modified_at='" . $this->db->escape($order['date_modified']) . "',order_id=" . (int)$order['order_id'] . " WHERE worker_id=1");
            $processed++;
        }
        $this->db->query("DELETE FROM \x60" . DB_PREFIX . "blackbox_check\x60 WHERE checked_at < DATE_SUB(NOW(),INTERVAL 31 DAY) LIMIT 500");
        return ['status' => 'ok', 'processed' => $processed, 'failed' => 0];
    }

    private function key(string $phone): ?string {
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
        $result = [];
        foreach ($orders as $order) {
            $key = $this->key((string)($order['telephone'] ?? ''));
            if ($key !== null) {
                $keys[(int)$order['order_id']] = $key;
            } else {
                $result[(int)$order['order_id']] = ['state' => 'invalid', 'count' => null, 'checked_at' => null];
            }
        }
        if (!$keys) {
            return $result;
        }
        $values = implode(',', array_map(static fn(string $key): string => "'" . $key . "'", array_unique($keys)));
        $rows = [];
        $ttl = max(1, min(30, (int)($this->config->get('config_blackbox_cache_days') ?: 7)));
        try {
            $query = $this->db->query("SELECT *, CASE WHEN LEFT(state,5)='error' OR state='unknown' THEN checked_at < DATE_SUB(NOW(), INTERVAL 4 MINUTE) ELSE checked_at < DATE_SUB(NOW(), INTERVAL " . $ttl . " DAY) END AS stale FROM \x60" . DB_PREFIX . "blackbox_check\x60 WHERE phone_key IN (" . $values . ")");
            foreach ($query->rows as $row) {
                $rows[$row['phone_key']] = $row;
            }
        } catch (\Throwable $e) {
            // A missing migration or unavailable cache must not break order processing.
            return $result;
        }
        foreach ($keys as $id => $key) {
            if (isset($rows[$key])) {
                $row = $rows[$key];
                $state = (string)$row['state'];
                $reason = str_starts_with($state, 'error_') ? substr($state, 6) : null;
                $httpStatus = null;
                if ($reason !== null && preg_match('/^(http|auth|limit)_([3-5][0-9]{2})$/D', $reason, $parts)) {
                    $reason = $parts[1];
                    $httpStatus = (int)$parts[2];
                }
                $result[$id] = ['state' => ((int)$row['stale'] && in_array($state, ['clean','match'], true)) ? 'stale' : ($reason !== null ? 'error' : $state),
                    'count' => $row['complaints'] === null ? null : (int)$row['complaints'],
                    'checked_at' => $row['checked_at']];
                $meta = json_decode((string)($row['details_json'] ?? ''), true);
                $result[$id]['metadata_ready'] = is_array($meta);
                // Parser revisions refresh unresolved matches, without spending quota on already resolved clean results.
                $olderFormat = ($meta['format'] ?? 0) !== BlackBoxClient::RESULT_FORMAT;
                $result[$id]['retry_due'] = (bool)$row['stale'] || !is_array($meta) || ($olderFormat && ($state === 'unknown' || ($state === 'match' && $row['complaints'] === null)));
                // Older responses are refreshed on the next explicit/automatic check, not on page render.
                if (is_array($meta)) {
                    foreach (['details','quota','api_code','schema'] as $field) {
                        if (isset($meta[$field])) { $result[$id][$field] = $meta[$field]; }
                    }
                }
                if ($reason !== null) {
                    $result[$id]['reason'] = $reason;
                    if ($httpStatus !== null) { $result[$id]['http_status'] = $httpStatus; }
                }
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
        if (!$force && $cached['checked_at'] !== null && !empty($cached['metadata_ready']) && empty($cached['retry_due']) && $cached['state'] !== 'stale' && !($cached['state'] === 'error' && ($cached['reason'] ?? '') === 'http' && !isset($cached['http_status']))) {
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
            if (!$force && $cached['checked_at'] !== null && !empty($cached['metadata_ready']) && empty($cached['retry_due']) && $cached['state'] !== 'stale' && !($cached['state'] === 'error' && ($cached['reason'] ?? '') === 'http' && !isset($cached['http_status']))) {
                return $cached;
            }
            $this->ensureDetailsSchema();
            $client = new BlackBoxClient((string)$this->config->get('config_blackbox_api_key'));
            $result = $client->lookup($phone);
            // Keep the diagnostic category in the existing state column (no schema change).
            $reason = $result['reason'] ?? '';
            $state = $result['state'] === 'error' && in_array($reason, ['api','auth','limit','network','schema','curl','http','params','missing','server'], true)
                ? 'error_' . $reason : $result['state'];
            $httpStatus = (int)($result['http_status'] ?? 0);
            if (in_array($reason, ['http', 'auth', 'limit'], true) && $httpStatus >= 300 && $httpStatus <= 599) {
                $state .= '_' . $httpStatus;
            }
            $state = $this->db->escape($state);
            $count = $result['count'] === null ? 'NULL' : (string)(int)$result['count'];
            $meta = array_intersect_key($result, array_flip(['details','quota','api_code','schema','format']));
            $meta['format'] = BlackBoxClient::RESULT_FORMAT;
            $meta = $this->db->escape(json_encode((object)$meta, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
            $this->db->query("INSERT INTO \x60" . DB_PREFIX . "blackbox_check\x60 SET phone_key='" . $key . "',state='" . $state . "',complaints=" . $count . ",details_json='" . $meta . "',checked_at=NOW() ON DUPLICATE KEY UPDATE state=VALUES(state),complaints=VALUES(complaints),details_json=VALUES(details_json),checked_at=NOW()");
            return $this->cached([$order])[$id] ?? $unknown;
        } finally {
            $this->db->query("SELECT RELEASE_LOCK('" . $lock . "')");
        }
    }

    /**
     * Report only a confirmed non-collection. Reserve the waybill before
     * transmission: a timeout does not prove that the provider rejected it.
     */
    public function report(array $order, array $fields, int $userId): string {
        if (!$this->enabled() || $userId < 1) {
            return 'denied';
        }
        $phone = (string)($order['telephone'] ?? '');
        if ($this->key($phone) === null) {
            return 'invalid';
        }
        $carrier = (int)($fields['carrier'] ?? 0);
        $ttn = trim((string)($fields['ttn'] ?? ''));
        $date = trim((string)($fields['date'] ?? ''));
        $comment = trim((string)($fields['comment'] ?? ''));
        $cost = $fields['cost'] ?? '';
        $lastName = trim((string)($fields['lastname'] ?? $order['lastname'] ?? ''));
        $firstName = trim((string)($fields['firstname'] ?? $order['firstname'] ?? ''));
        if (!in_array($carrier, [1, 4], true) || !preg_match('/^[0-9]{6,30}$/D', $ttn)
            || !is_numeric($cost) || !is_finite((float)$cost) || (float)$cost <= 0
            || (float)$cost > 1000000 || strlen($comment) > 4000
            || $lastName === '' || strlen($lastName) > 256 || strlen($firstName) > 256 || $comment === '') {
            return 'invalid';
        }
        if ($date !== '') {
            $parsed = \DateTimeImmutable::createFromFormat('!d.m.Y', $date);
            if (!$parsed || $parsed->format('d.m.Y') !== $date || $parsed > new \DateTimeImmutable('today')) {
                return 'invalid';
            }
        }
        // Stable fingerprint across API key changes. No raw TTN is stored here.
        $key = hash('sha256', $carrier . ':' . $ttn);
        $lock = 'br:' . substr($key, 0, 60);
        $locked = $this->db->query("SELECT GET_LOCK('" . $lock . "',0) AS acquired");
        if ((int)($locked->row['acquired'] ?? 0) !== 1) {
            return 'duplicate';
        }
        try {
            $table = "\x60" . DB_PREFIX . "blackbox_report\x60";
            $existing = $this->db->query("SELECT state FROM " . $table . " WHERE report_key='" . $key . "'");
            if ($existing->num_rows) {
                return 'duplicate';
            }
            $this->db->query("INSERT INTO " . $table . " SET report_key='" . $key . "',order_id=" . (int)$order['order_id'] . ",user_id=" . $userId . ",state='pending',created_at=NOW()");
            try {
                $client = new BlackBoxClient((string)$this->config->get('config_blackbox_api_key'));
                $accepted = $client->report([
                    'phonenumber' => $phone, 'type_track' => $carrier, 'ttn' => $ttn,
                    'last_name' => $lastName, 'first_name' => $firstName,
                    'city' => (string)($order['shipping_city'] ?? ''), 'comment' => $comment,
                    'date' => $date, 'cost' => (float)$cost
                ]);
            } catch (\Throwable $e) {
                $code = (int)$e->getCode();
                // Documented rejection: allow correction; 152 means already present.
                if (in_array($code, [101,102,103,104,151,153,154], true)) {
                    $this->db->query("DELETE FROM " . $table . " WHERE report_key='" . $key . "' AND state='pending'");
                    return 'api_' . $code;
                }
                if ($code === 152) {
                    $this->db->query("UPDATE " . $table . " SET state='duplicate' WHERE report_key='" . $key . "'");
                    $this->db->query("DELETE FROM \x60" . DB_PREFIX . "blackbox_check\x60 WHERE phone_key='" . $this->key($phone) . "'");
                    return 'api_152';
                }
                $accepted = false;
            }
            $state = $accepted ? 'submitted' : 'ambiguous';
            $this->db->query("UPDATE " . $table . " SET state='" . $state . "' WHERE report_key='" . $key . "'");
            // Invalidate all cached orders sharing this phone, even after an uncertain submission.
            $this->db->query("DELETE FROM \x60" . DB_PREFIX . "blackbox_check\x60 WHERE phone_key='" . $this->key($phone) . "'");
            return $state;
        } finally {
            $this->db->query("SELECT RELEASE_LOCK('" . $lock . "')");
        }
    }
}
