<?php
namespace CodeCart\Core;

/** Store-wide order read state; existing orders are grandfathered at activation. */
final class OrderReadState {
    public static function install($db, string $prefix): void {
        if (!preg_match('/^[a-zA-Z0-9_]*$/D', $prefix)) {
            throw new \InvalidArgumentException('Invalid database prefix');
        }
        $table = $prefix . 'codecart_order_seen';
        $db->query("CREATE TABLE IF NOT EXISTS `" . $table . "` (
            order_id INT NOT NULL,
            seen_at DATETIME NOT NULL,
            baseline_order_id INT NOT NULL DEFAULT 0,
            PRIMARY KEY (order_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        // The sentinel is initialized once, including on an upgraded store with old orders.
        $db->query("INSERT IGNORE INTO `" . $table . "` (order_id, seen_at, baseline_order_id)
            SELECT 0, NOW(), COALESCE(MAX(order_id), 0) FROM `" . $prefix . "order`");
    }

    private static function available($db): bool {
        $table = $db->escape(DB_PREFIX . 'codecart_order_seen');
        return (bool)$db->query("SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE()
            AND TABLE_NAME='" . $table . "' AND TABLE_TYPE='BASE TABLE' LIMIT 1")->num_rows;
    }

    /** FTP-only upgrades may not have run the installer migration. Initialize once on demand.
     * Existing orders become the baseline; never reset an existing baseline or read markers.
     * If database privileges are insufficient, the optional highlight must not break orders.
     */
    private static function ready($db): bool {
        try {
            if (self::available($db)) {
                return true;
            }
            self::install($db, DB_PREFIX);
            return self::available($db);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Fetch only the sentinel and visible order IDs, never the full order history. */
    public static function unreadIds($db, array $orderIds): array {
        $ids = array_values(array_unique(array_filter(array_map('intval', $orderIds), static fn($id) => $id > 0)));
        if (!$ids || !self::ready($db)) {
            return array();
        }
        $rows = $db->query("SELECT order_id, baseline_order_id FROM `" . DB_PREFIX . "codecart_order_seen`
            WHERE order_id IN (0," . implode(',', $ids) . ")")->rows;
        $baseline = null;
        $seen = array();
        foreach ($rows as $row) {
            $id = (int)$row['order_id'];
            if ($id === 0) {
                $baseline = (int)$row['baseline_order_id'];
            } else {
                $seen[$id] = true;
            }
        }
        if ($baseline === null) {
            return array();
        }
        $unread = array();
        foreach ($ids as $id) {
            if ($id > $baseline && !isset($seen[$id])) {
                $unread[$id] = true;
            }
        }
        return $unread;
    }

    public static function markSeen($db, int $orderId): void {
        if ($orderId <= 0 || !self::ready($db)) {
            return;
        }
        $table = DB_PREFIX . 'codecart_order_seen';
        $db->query("INSERT IGNORE INTO `" . $table . "` (order_id, seen_at, baseline_order_id)
            SELECT " . $orderId . ", NOW(), 0 FROM `" . $table . "` WHERE order_id=0
            AND baseline_order_id < " . $orderId);
    }
}
