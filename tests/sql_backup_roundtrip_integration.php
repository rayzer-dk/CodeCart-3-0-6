<?php
declare(strict_types=1);
// Only disposable CI services. Never use a merchant database.
if (getenv('CC_SCHEMA_TEST_HOST') !== '127.0.0.1') { throw new RuntimeException('Isolated database fixture required'); }
define('DB_DATABASE', 'cc_schema_test');
define('DB_PREFIX', 'qa_restore_' . bin2hex(random_bytes(6)) . '_');
require dirname(__DIR__) . '/upload/system/library/codecart/src/SqlBackup.php';
$pdo = new PDO('mysql:host=127.0.0.1;port=3306;dbname=cc_schema_test;charset=utf8mb4', 'cc_test', 'cc_test', array(PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_STRINGIFY_FETCHES=>true));
$db = new class($pdo) {
    private $pdo;
    public function __construct(PDO $pdo) { $this->pdo = $pdo; }
    public function query($sql) {
        $st = $this->pdo->query($sql);
        $rows = $st->columnCount() ? $st->fetchAll(PDO::FETCH_ASSOC) : array();
        return (object)array('rows'=>$rows,'row'=>$rows[0] ?? array(),'num_rows'=>count($rows));
    }
};
function backupCheck(bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
}
// SHOW CREATE TABLE can render equivalent implicit defaults differently after replay.
// Compare actual dictionary metadata for this plain InnoDB fixture, not DDL text.
function backupSchema(PDO $pdo, string $table): array {
    $queries = array(
        'table' => 'SELECT ENGINE, ROW_FORMAT, TABLE_COLLATION, CREATE_OPTIONS, TABLE_COMMENT, AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',
        'columns' => 'SELECT ORDINAL_POSITION, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, CHARACTER_SET_NAME, COLLATION_NAME, EXTRA, GENERATION_EXPRESSION, COLUMN_COMMENT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION',
        'indexes' => 'SELECT INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME, COLLATION, SUB_PART, INDEX_TYPE, NULLABLE, INDEX_COMMENT FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY INDEX_NAME, SEQ_IN_INDEX'
    );
    $result = array();
    foreach ($queries as $key => $query) {
        $statement = $pdo->prepare($query);
        $statement->execute(array($table));
        $result[$key] = $statement->fetchAll(PDO::FETCH_ASSOC);
    }
    backupCheck(count($result['table']) === 1 && count($result['columns']) === 5 && count($result['indexes']) === 2, 'Fixture dictionary completeness');
    return $result;
}
$name = DB_PREFIX . 'fixture';
$table = "`" . $name . "`";
$path = tempnam(sys_get_temp_dir(), 'cc-backup-');
if ($path === false) { throw new RuntimeException('Temporary file unavailable'); }
$created = false;
try {
    $pdo->exec("CREATE TABLE " . $table . " (id INT NOT NULL PRIMARY KEY, label VARCHAR(100) NOT NULL, amount DECIMAL(12,4) NOT NULL, payload VARBINARY(16) NOT NULL, note VARCHAR(100) NULL, KEY label_idx(label)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $created = true;
    $insert = $pdo->prepare("INSERT INTO " . $table . " VALUES (?,?,?,?,?)");
    for ($i=1; $i<=121; $i++) {
        $insert->execute(array($i, $i === 1 ? '' : "Їжак Å æ ø 中文 😀 ' ; " . $i, $i === 1 ? '-12.3400' : '0.0123', $i === 1 ? '' : hex2bin('00ff803b'), $i % 3 === 0 ? null : "quoted;\ntext"));
    }
    $select = "SELECT id,label,amount,HEX(payload) AS payload,note FROM " . $table . " ORDER BY id";
    $expected = $pdo->query($select)->fetchAll(PDO::FETCH_ASSOC);
    $schema = $pdo->query("SHOW CREATE TABLE " . $table)->fetch(PDO::FETCH_ASSOC);
    $dictionary = backupSchema($pdo, $name);
    $backup = new \CodeCart\Core\SqlBackup($db);
    backupCheck($backup->dump(array($name), $path, 50) === 1 && $backup->verify($path), 'Complete backup across batches');
    $pdo->exec("DROP TABLE " . $table);
    // Execute only the trusted generated fixture's own SQL, never uploaded/user SQL.
    $statement = '';
    foreach (file($path, FILE_IGNORE_NEW_LINES) as $line) {
        if ($statement === '' && (trim($line) === '' || str_starts_with($line, '--'))) { continue; }
        $statement .= $line . "\n";
        if (!str_ends_with(rtrim($line), ';')) { continue; }
        backupCheck(preg_match('~^(?:CREATE TABLE IF NOT EXISTS|TRUNCATE TABLE|INSERT INTO) `' . preg_quote($name, '~') . '`~', $statement) === 1, 'Only fixture table statements permitted');
        $pdo->exec($statement);
        $statement = '';
    }
    backupCheck($statement === '', 'No unfinished SQL statement');
    backupCheck($expected === $pdo->query($select)->fetchAll(PDO::FETCH_ASSOC), 'Exact data restored: decimals, Unicode, binary, NULL and empty strings');
    $restoredDdl = $pdo->query("SHOW CREATE TABLE " . $table)->fetch(PDO::FETCH_ASSOC);
    $restoredDictionary = backupSchema($pdo, $name);
    if ($schema !== $restoredDdl) {
        echo 'Original DDL: ' . json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL;
        echo 'Restored DDL: ' . json_encode($restoredDdl, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . PHP_EOL;
    }
    foreach ($dictionary as $section => $expectedMetadata) {
        if ($expectedMetadata !== $restoredDictionary[$section]) {
            throw new RuntimeException('Restored dictionary mismatch (' . $section . '): ' . json_encode(array('before'=>$expectedMetadata,'after'=>$restoredDictionary[$section]), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        }
    }
    $raw = file_get_contents($path);
    file_put_contents($path, substr($raw, 0, (int)strrpos($raw, \CodeCart\Core\SqlBackup::COMPLETE_MARKER)));
    backupCheck(!$backup->verify($path), 'Truncated backup rejected');
    echo "PASS: SQL backup round-trip on " . $pdo->getAttribute(PDO::ATTR_SERVER_VERSION) . " (121 rows).\n";
} finally {
    if ($created) { $pdo->exec("DROP TABLE IF EXISTS " . $table); }
    unlink($path);
}
