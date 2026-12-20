<?php
declare(strict_types=1);
// Only on a disposable CI MySQL/MariaDB instance, never on a store database.
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--ci') { exit(2); }
require_once dirname(__DIR__).'/upload/system/library/db/mysqli.php';
require_once dirname(__DIR__).'/upload/system/library/codecart/src/DatabaseModernizer.php';
use CodeCart\Core\DatabaseModernizer;

function verify(bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$name = 'codecart_collation_qa_'.bin2hex(random_bytes(6));
define('DB_DATABASE', $name);
define('DB_PREFIX', 'qa_');
$admin = new mysqli('127.0.0.1', 'root', 'root', '', 3306);
$admin->query('CREATE DATABASE '.$name.' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$db = null;
try {
    $db = new \DB\MySQLi('127.0.0.1', 'root', 'root', $name, '3306');
    $db->query("CREATE TABLE qa_setting (setting_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, store_id INT NOT NULL, code VARCHAR(64) NOT NULL, `key` VARCHAR(128) NOT NULL, value TEXT NOT NULL, serialized TINYINT NOT NULL DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->query("CREATE TABLE qa_avif_webp_image_pro_optimizer_queue (queue_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, image_path VARCHAR(512) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '', message TEXT NOT NULL, UNIQUE KEY idx_image_path (image_path(190))) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->query("INSERT INTO qa_avif_webp_image_pro_optimizer_queue (image_path,message) VALUES ('catalog/Example.jpg',''),('catalog/example.jpg','')");
    // Reproduce the exact original failure on a disposable copy.
    $db->query("CREATE TABLE qa_collision_proof LIKE qa_avif_webp_image_pro_optimizer_queue");
    $db->query("INSERT INTO qa_collision_proof SELECT * FROM qa_avif_webp_image_pro_optimizer_queue");
    $collision = false;
    try {
        $db->query("ALTER TABLE qa_collision_proof CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    } catch (Throwable $e) { $collision = (int)$e->getCode() === 1062; }
    verify($collision, 'Original bulk conversion must reproduce duplicate key 1062');
    $db->query("DROP TABLE qa_collision_proof");

    $registry = new class($db) {
        private $db;
        public function __construct($db) { $this->db = $db; }
        public function get($key) { return $key === 'db' ? $this->db : null; }
    };
    $modernizer = new DatabaseModernizer($registry);
    $first = $modernizer->preflight();
    verify($first['summary']['charset'] === 0 && !$first['tables'], 'Intentional utf8mb4_bin must not be reported as legacy');
    $result = $modernizer->migrate();
    verify(!$result['changed'] && !$result['errors'], 'Already modern queue must never be converted');
    $meta = $db->query("SELECT COLLATION_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='qa_avif_webp_image_pro_optimizer_queue' AND COLUMN_NAME='image_path'");
    verify($meta->row['COLLATION_NAME'] === 'utf8mb4_bin', 'Path comparison contract changed');
    verify((int)$db->query("SELECT COUNT(*) AS n FROM qa_avif_webp_image_pro_optimizer_queue")->row['n'] === 2, 'Queue records lost');
    verify($db->query("SELECT value FROM qa_setting WHERE `key`='codecart_db_modernization_required'")->row['value'] === '0', 'Healthy binary collation kept stale flag');

    // A view can expose legacy character metadata without being a migratable base table.
    require_once dirname(__DIR__).'/upload/system/library/codecart/migration.php';
    $db->query("CREATE VIEW qa_legacy_view AS SELECT CONVERT(message USING latin1) AS legacy_text FROM qa_avif_webp_image_pro_optimizer_queue");
    $config = new class {
        public function set($key, $value) {}
    };
    $log = new class {
        public $messages = array();
        public function write($message) { $this->messages[] = $message; }
    };
    $migrationRegistry = new class($db, $config, $log) {
        private $objects;
        public function __construct($db, $config, $log) { $this->objects = array('db'=>$db, 'config'=>$config, 'log'=>$log); }
        public function get($key) { return $this->objects[$key] ?? null; }
    };
    $migration = new \CodeCart\Migration($migrationRegistry);
    $refresh = new ReflectionMethod($migration, 'updateDatabaseModernizationFlag');
    $refresh->invoke($migration);
    verify($db->query("SELECT value FROM qa_setting WHERE `key`='codecart_db_modernization_required'")->row['value'] === '0', 'View must not trigger a modernization warning');
    verify(!$log->messages, 'Healthy base tables must not generate a modernization warning');
    $db->query("DROP VIEW qa_legacy_view");

    // The health dashboard must exclude exactly the intentional BlackBox hash keys,
    // while continuing to detect actual legacy text columns.
    require_once dirname(__DIR__).'/upload/system/library/codecart/src/DashboardHealth.php';
    $dashboard = new \CodeCart\Core\DashboardHealth($registry);
    $readDatabaseState = new ReflectionMethod($dashboard, 'databaseState');
    $baseline = $readDatabaseState->invoke($dashboard);
    $db->query("CREATE TABLE qa_blackbox_check (phone_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY, detail VARCHAR(20)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->query("CREATE TABLE qa_blackbox_report (report_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $health = $readDatabaseState->invoke($dashboard);
    verify($health['state'] === 'ok' && $health['legacy_columns'] === 0, 'Valid ASCII BlackBox keys must not make the dashboard fail');
    verify($health['text_columns'] === $baseline['text_columns'] + 1 && $health['utf8mb4_columns'] === $health['text_columns'], 'Required Unicode column count must exclude only the two hash keys');
    $db->query("ALTER TABLE qa_blackbox_check ADD COLUMN other_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin");
    $db->query("ALTER TABLE qa_blackbox_report MODIFY report_key CHAR(63) CHARACTER SET ascii COLLATE ascii_bin NOT NULL");
    $health = $readDatabaseState->invoke($dashboard);
    verify($health['state'] === 'warning' && $health['legacy_columns'] === 2, 'Unexpected ASCII keys must remain visible');
    verify(str_contains($health['legacy_column_details'], 'qa_blackbox_check.other_key') && str_contains($health['legacy_column_details'], 'qa_blackbox_report.report_key') && !str_contains($health['legacy_column_details'], 'qa_blackbox_check.phone_key'), 'Dashboard details must identify only actual mismatches');
    $db->query("DROP TABLE qa_blackbox_check, qa_blackbox_report");

    // Optional order read state is installed explicitly, is persistent, and does not
    // retroactively highlight old orders when the store is upgraded.
    require_once dirname(__DIR__).'/upload/system/library/codecart/src/OrderReadState.php';
    $db->query("CREATE TABLE qa_order (order_id INT NOT NULL PRIMARY KEY) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->query("INSERT INTO qa_order VALUES (40), (41)");
    \CodeCart\Core\OrderReadState::install($db, DB_PREFIX);
    verify(!\CodeCart\Core\OrderReadState::unreadIds($db, array(40,41)), 'Existing orders must not be retroactively unread');
    $db->query("INSERT INTO qa_order VALUES (42), (43)");
    verify(\CodeCart\Core\OrderReadState::unreadIds($db, array(40,42,43)) === array(42=>true,43=>true), 'Only new orders must be unread');
    \CodeCart\Core\OrderReadState::markSeen($db, 42);
    \CodeCart\Core\OrderReadState::install($db, DB_PREFIX);
    verify(\CodeCart\Core\OrderReadState::unreadIds($db, array(40,42,43)) === array(43=>true), 'Opening an order must persist, and repair must not reset baseline');

    // Mixed legacy/sensitive tables need deliberate per-column migration.
    $db->query("ALTER TABLE qa_avif_webp_image_pro_optimizer_queue ADD COLUMN old_text VARCHAR(20) CHARACTER SET utf8 COLLATE utf8_general_ci NOT NULL DEFAULT ''");
    $db->query("CREATE TABLE qa_ordinary_legacy (id INT NOT NULL PRIMARY KEY, message VARCHAR(20) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci");
    $refresh->invoke($migration);
    $refresh->invoke($migration);
    verify(count($log->messages) === 1, 'Required warning must be logged once per transition');
    $result = $modernizer->migrate();
    verify(in_array('qa_ordinary_legacy', $result['changed'], true), 'Ordinary legacy table must still be converted');
    verify(!in_array('qa_avif_webp_image_pro_optimizer_queue', $result['changed'], true), 'Sensitive mixed table must not be bulk converted');
    verify(!$result['errors'], 'Sensitive table must be blocked before executing unsafe DDL');
    verify(count($result['skipped']) === 1 && $result['skipped'][0]['table'] === 'qa_avif_webp_image_pro_optimizer_queue', 'Missing explicit mixed-table preflight blocker');
    verify($db->query("SELECT value FROM qa_setting WHERE `key`='codecart_db_modernization_required'")->row['value'] === '1', 'Unresolved legacy column must remain visible');
    echo "PASS: actual 1062 reproduction, binary queue preserved, mixed conversion blocked, ordinary migration preserved.\n";
} finally {
    unset($db);
    $admin->query('DROP DATABASE '.$name);
    $admin->close();
}
