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
