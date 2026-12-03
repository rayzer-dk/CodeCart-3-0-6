<?php
namespace CodeCart\Extension\MonobankPayment;
final class Schema {
    public static function ensure($db): void {
        $table = DB_PREFIX . 'monobank_modern_invoice';
        $pending = DB_PREFIX . 'monobank_modern_webhook_pending';
        $lockName = 'cc_mono_schema_' . substr(hash('sha256', DB_DATABASE . '|' . DB_PREFIX), 0, 24);
        $lock = $db->query("SELECT GET_LOCK('" . $lockName . "', 5) AS acquired");
        if (empty($lock->row['acquired'])) { throw new \RuntimeException('Monobank schema maintenance is busy.'); }
        try {
            $db->query("CREATE TABLE IF NOT EXISTS {$table} (monobank_invoice_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, order_id INT UNSIGNED NOT NULL, invoice_id VARCHAR(128) NOT NULL, page_url VARCHAR(2048) NOT NULL DEFAULT '', reference VARCHAR(128) NOT NULL, amount BIGINT UNSIGNED NOT NULL, currency CHAR(3) NOT NULL DEFAULT 'UAH', status VARCHAR(32) NOT NULL DEFAULT 'created', modified_date VARCHAR(40) NOT NULL DEFAULT '', date_added DATETIME NOT NULL, date_modified DATETIME NOT NULL, PRIMARY KEY (monobank_invoice_id), UNIQUE KEY uq_invoice_id (invoice_id), KEY idx_order (order_id,monobank_invoice_id), KEY idx_reference (reference)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $indexes = array_column($db->query("SHOW INDEX FROM {$table}")->rows, 'Key_name');
            $changes = array();
            if (!in_array('idx_order', $indexes, true)) { $changes[] = 'ADD KEY idx_order (order_id,monobank_invoice_id)'; }
            if (!in_array('idx_reference', $indexes, true)) { $changes[] = 'ADD KEY idx_reference (reference)'; }
            if (in_array('uq_order_id', $indexes, true)) { $changes[] = 'DROP INDEX uq_order_id'; }
            if ($changes) { $db->query("ALTER TABLE {$table} " . implode(', ', $changes)); }
            $db->query("CREATE TABLE IF NOT EXISTS {$pending} (event_hash CHAR(64) NOT NULL, invoice_id VARCHAR(128) NOT NULL, reference VARCHAR(128) NOT NULL DEFAULT '', status VARCHAR(32) NOT NULL, amount BIGINT UNSIGNED NOT NULL DEFAULT 0, ccy INT UNSIGNED NOT NULL DEFAULT 0, modified_date VARCHAR(40) NOT NULL, resolved TINYINT(1) NOT NULL DEFAULT 0, date_added DATETIME NOT NULL, PRIMARY KEY (event_hash), KEY idx_invoice (invoice_id), KEY idx_resolved (resolved,date_added)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } finally {
            $db->query("SELECT RELEASE_LOCK('" . $lockName . "')");
        }
    }
}
