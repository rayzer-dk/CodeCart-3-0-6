<?php
declare(strict_types=1);
define('DB_PREFIX', 'qa_');
require dirname(__DIR__) . '/upload/system/library/codecart/src/SearchStats.php';
use CodeCart\Core\SearchStats;
final class SearchStatsFakeDb {
    public array $sql = [];
    public bool $exists = false;
    public int $failure = 0;
    public function query($sql) {
        $this->sql[] = $sql;
        if (str_starts_with($sql, 'CREATE TABLE IF NOT EXISTS')) {
            $this->exists = true;
            return true;
        }
        if ($this->failure) {
            throw new RuntimeException('other error', $this->failure);
        }
        if (!$this->exists) {
            throw new RuntimeException('missing table', 1146);
        }
        return (object)['rows'=>[], 'row'=>['total'=>0]];
    }
}
$db = new SearchStatsFakeDb();
SearchStats::query($db, 'SELECT * FROM qa_codecart_search_query');
if (count($db->sql) !== 3 || !$db->exists || !str_contains($db->sql[1], 'CREATE TABLE IF NOT EXISTS')) {
    throw new RuntimeException('Missing-table repair failed');
}
SearchStats::query($db, 'SELECT * FROM qa_codecart_search_query');
if (count($db->sql) !== 4) throw new RuntimeException('Unnecessary DDL on healthy table');
$db->failure = 1054;
try {
    SearchStats::query($db, 'SELECT * FROM qa_codecart_search_query');
    throw new RuntimeException('Unexpected suppression');
} catch (RuntimeException $e) {
    if ($e->getCode() !== 1054 || count($db->sql) !== 5) throw $e;
}
echo "PASS: missing search table repair, healthy fast path and unrelated errors preserved.\n";

require dirname(__DIR__).'/upload/system/engine/model.php';
require dirname(__DIR__).'/upload/system/library/codecart/src/SmartSearch.php';
require dirname(__DIR__).'/upload/admin/model/catalog/search_query.php';
require dirname(__DIR__).'/upload/admin/model/report/online.php';
$db2 = new class {
    public array $sql = [];
    public function escape($value) { return addslashes($value); }
    public function query($sql) {
        $this->sql[] = $sql;
        return (object)['rows'=>[], 'row'=>['total'=>0]];
    }
};
$registry = new class($db2) {
    private $db;
    public function __construct($db) { $this->db = $db; }
    public function get($key) { return $key === 'db' ? $this->db : null; }
};
SearchStats::record($db2, 7, 2, 'Fixture pump', 0);
if (!str_contains($db2->sql[0], "store_id = '7'") || !str_contains($db2->sql[0], "query_text = 'fixture pump'") || !str_contains($db2->sql[0], "zero_results = '1'")) {
    throw new RuntimeException('Submitted query is not recorded with its original store and result state');
}
$stats = new ModelCatalogSearchQuery($registry);
$stats->getQueries(30, true, 0, 25, 7);
$stats->getTotalQueries(30, true, 7);
$stats->clear(7);
foreach (array_slice($db2->sql, 1, 3) as $sql) {
    if (!str_contains($sql, 'WHERE store_id = 7')) { throw new RuntimeException('Unscoped search report operation'); }
}
if (!str_starts_with($db2->sql[3], 'DELETE FROM ') || !str_contains($db2->sql[3], 'codecart_search_query')) {
    throw new RuntimeException('Incorrect report deletion target');
}
$online = new ModelReportOnline($registry);
$key = str_repeat('a',64);
$online->removeEntries([$key, $key, 'invalid', ['invalid']]);
if (!str_contains($db2->sql[4], "WHERE visitor_key IN ('".$key."')") || !str_contains($db2->sql[4], 'customer_online')) {
    throw new RuntimeException('Incorrect visitor report deletion target');
}
$online->removeEntries(['invalid']);
if (count($db2->sql) !== 5) { throw new RuntimeException('Invalid selections must never trigger deletion'); }
echo "PASS: submitted search recorded, store-scoped report operations and validated visitor keys.\n";
