<?php
namespace CodeCart\Core;

final class SchemaRegistry {
    private $db;
    private $expected;
    private $mariaDb = null;
    private array $severityCounts = array();
    private $registry;

    public function __construct($registry) {
        $this->registry = $registry;
        $this->db = $registry->get('db');
        $file = DIR_SYSTEM . 'config/codecart_schema.json';
        $json = is_file($file) ? json_decode((string)file_get_contents($file), true) : array();
        $this->expected = is_array($json) ? $json : array();
    }

    public function expectedVersion(): string {
        return isset($this->expected['version']) ? (string)$this->expected['version'] : '';
    }

    public function diff(int $limit = 300): array {
        $limit = max(1, min(1000, $limit));
        $issues = array();
        $this->severityCounts = array('error'=>0,'warning'=>0,'info'=>0);
        $summary = array('tables_present'=>0,'missing_tables'=>0,'missing_columns'=>0,'type_mismatches'=>0,'engine_mismatches'=>0,'charset_mismatches'=>0,'column_collation_mismatches'=>0,'missing_indexes'=>0,'external_tables'=>0,'external_columns'=>0,'external_indexes'=>0,'redundant_index_candidates'=>0,'blocking_issues'=>0,'warnings'=>0,'informational'=>0);
        $tables = isset($this->expected['tables']) && is_array($this->expected['tables']) ? $this->expected['tables'] : array();
        $summary['tables_expected'] = count($tables);
        $dbName = defined('DB_DATABASE') ? DB_DATABASE : '';

        // Database defaults are separate from table collations: report them
        // explicitly so a healthy table scan does not hide utf8mb3 defaults.
        try {
            $dbDefaults = $this->db->query('SELECT DEFAULT_CHARACTER_SET_NAME AS db_charset, DEFAULT_COLLATION_NAME AS db_collation FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = DATABASE() LIMIT 1');
            if (!empty($dbDefaults->row)) {
                $defaultCharset = strtolower((string)($dbDefaults->row['db_charset'] ?? ''));
                $defaultCollation = strtolower((string)($dbDefaults->row['db_collation'] ?? ''));
                if ($defaultCharset !== 'utf8mb4' || $defaultCollation !== 'utf8mb4_unicode_ci') {
                    $summary['charset_mismatches']++;
                    $this->issue($issues, $limit, 'database_default', $dbName, '', $defaultCharset . ' / ' . $defaultCollation . ' -> utf8mb4 / utf8mb4_unicode_ci', 'warning', 'core', true);
                }
            }
        } catch (\Throwable $e) {
            // Lack of metadata privileges must not prevent the table schema scan.
        }

        $actualTables = array();
        $q = $this->db->query("SELECT TABLE_NAME, ENGINE, TABLE_COLLATION, DATA_LENGTH, INDEX_LENGTH FROM information_schema.TABLES WHERE TABLE_SCHEMA = '" . $this->db->escape($dbName) . "'");
        foreach ($q->rows as $row) { $actualTables[(string)$row['TABLE_NAME']] = $row; }
        $expectedPhysical=array(); foreach(array_keys($tables) as $base){$expectedPhysical[DB_PREFIX.$base]=true;}

        $columns = array();
        $q = $this->db->query("SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, CHARACTER_SET_NAME, COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '" . $this->db->escape($dbName) . "'");
        foreach ($q->rows as $row) { $columns[(string)$row['TABLE_NAME']][(string)$row['COLUMN_NAME']] = $row; }

        $indexes = array();
        $q = $this->db->query("SELECT * FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = '" . $this->db->escape($dbName) . "' ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX");
        foreach ($q->rows as $row) {
            $t=(string)$row['TABLE_NAME']; $n=(string)$row['INDEX_NAME'];
            if (!isset($indexes[$t][$n])) { $indexes[$t][$n]=array('unique'=>(int)$row['NON_UNIQUE']===0,'columns'=>array(),'prefixes'=>array(),'type'=>strtoupper((string)($row['INDEX_TYPE'] ?? 'BTREE')),'usable'=>strtoupper((string)($row['IS_VISIBLE'] ?? 'YES'))!=='NO' && strtoupper((string)($row['IGNORED'] ?? 'NO'))!=='YES'); }
            $indexes[$t][$n]['columns'][]=(string)$row['COLUMN_NAME'];
            $indexes[$t][$n]['prefixes'][]=$row['SUB_PART'] ?? null;
        }

        foreach ($tables as $base => $spec) {
            $table = DB_PREFIX . $base;
            if (!isset($actualTables[$table])) {
                $summary['missing_tables']++;
                $this->issue($issues,$limit,'missing_table',$base,'','Missing table','error','core');
                continue;
            }
            $summary['tables_present']++;
            $actual = $actualTables[$table];
            if (!empty($spec['engine']) && strcasecmp((string)$actual['ENGINE'], (string)$spec['engine']) !== 0) {
                $summary['engine_mismatches']++;
                $this->issue($issues,$limit,'engine',$base,'',(string)$actual['ENGINE'].' != '.$spec['engine'],'warning','core',true);
            }
            $collation = strtolower((string)$actual['TABLE_COLLATION']);
            if (!empty($spec['charset']) && $collation !== strtolower((string)($spec['collation'] ?? $spec['charset'].'_unicode_ci'))) {
                $summary['charset_mismatches']++;
                $this->issue($issues,$limit,'charset',$base,'',$collation.' != '.($spec['collation'] ?? $spec['charset'].'_unicode_ci'),'warning','core',true);
            }
            $targetCollation = strtolower((string)($spec['collation'] ?? ($spec['charset'] ?? 'utf8mb4').'_unicode_ci'));
            foreach (($spec['columns'] ?? array()) as $name => $columnSpec) {
                if (!isset($columns[$table][$name])) {
                    $summary['missing_columns']++;
                    $this->issue($issues,$limit,'missing_column',$base,$name,'Missing column','error','core');
                    continue;
                }
                $meta = $columns[$table][$name];
                if (!empty($meta['COLLATION_NAME']) && strtolower((string)$meta['COLLATION_NAME']) !== $targetCollation) {
                    $summary['column_collation_mismatches']++;
                    $this->issue($issues,$limit,'column_collation',$base,$name,$meta['COLLATION_NAME'].' != '.$targetCollation,'warning','core',true);
                }
                $actualType=(string)$meta['COLUMN_TYPE'];
                $expectedType=(string)$columnSpec['type'];
                if (!$this->compatibleType($expectedType,$actualType)) {
                    $summary['type_mismatches']++;
                    $safeType = $this->isSafeTypeWidening($expectedType,$actualType);
                    $this->issue($issues,$limit,'type',$base,$name,$actualType.' != '.$expectedType,$safeType ? 'warning' : 'error','core',$safeType);
                }
            }
            foreach (($spec['indexes'] ?? array()) as $indexSpec) {
                if (!$this->hasCompatibleIndex($indexes[$table] ?? array(), $indexSpec)) {
                    $summary['missing_indexes']++;
                    $this->issue($issues,$limit,'missing_index',$base,implode(',', $indexSpec['columns']),$indexSpec['unique'] ? 'Missing unique index' : 'Missing index','warning','core',empty($indexSpec['unique']));
                }
            }
        }
        foreach($actualTables as $physical=>$row){if(!isset($expectedPhysical[$physical])){$summary['external_tables']++;$this->issue($issues,$limit,'external_table',$physical,'','Additional table (third-party/custom); informational only','info','external');}}
        foreach ($tables as $base => $spec) {
            $table = DB_PREFIX . $base;
            if (!isset($actualTables[$table])) { continue; }
            $expectedColumns = isset($spec['columns']) && is_array($spec['columns']) ? $spec['columns'] : array();
            foreach (array_keys($columns[$table] ?? array()) as $columnName) {
                if (!array_key_exists($columnName, $expectedColumns)) {
                    $summary['external_columns']++;
                    $this->issue($issues,$limit,'external_column',$base,$columnName,'Additional column (third-party/custom); informational only','info','external');
                }
            }
            $expectedIndexSignatures = array();
            foreach (($spec['indexes'] ?? array()) as $indexSpec) {
                $expectedIndexSignatures[] = (!empty($indexSpec['unique']) ? 'U:' : 'N:') . implode(',', array_values($indexSpec['columns'] ?? array()));
            }
            foreach (($indexes[$table] ?? array()) as $indexName => $indexData) {
                if ($indexName === 'PRIMARY') { continue; }
                // Redundant B-tree keys are advisory only: extensions may FORCE INDEX by name.
                if (empty($indexData['unique']) && ($indexData['usable']??true) && ($indexData['type']??'BTREE')==='BTREE' && !array_filter($indexData['prefixes']??array())) {
                    foreach (($indexes[$table]??array()) as $otherName=>$otherIndex) {
                        if ($otherName===$indexName) { continue; }
                        if (count($otherIndex['columns'])===count($indexData['columns']) && empty($otherIndex['unique']) && strcmp($otherName,$indexName)>0) { continue; }
                        if ($this->hasCompatibleIndex(array($otherIndex),array('unique'=>false,'columns'=>$indexData['columns']))) {
                            $summary['redundant_index_candidates']++;
                            $this->issue($issues,$limit,'redundant_index',$base,implode(',',$indexData['columns']),'Index '.$indexName.' is covered by '.$otherName.'; review before removing','info','core');
                            break;
                        }
                    }
                }
                $signature = (!empty($indexData['unique']) ? 'U:' : 'N:') . implode(',', $indexData['columns']);
                if (!in_array($signature, $expectedIndexSignatures, true)) {
                    $summary['external_indexes']++;
                    $this->issue($issues,$limit,'external_index',$base,implode(',', $indexData['columns']),'Additional index ' . $indexName . ' (third-party/custom); informational only','info','external');
                }
            }
        }

        $summary['blocking_issues']=$this->severityCounts['error'];
        $summary['warnings']=$this->severityCounts['warning'];
        $summary['informational']=$this->severityCounts['info'];
        return array('version'=>$this->expectedVersion(),'summary'=>$summary,'issues'=>$issues,'truncated'=>array_sum($this->severityCounts)>count($issues));
    }

    public function repairSafe(int $limit = 300, bool $allowLarge = false): array {
        $limit = max(1, min(1000, $limit));
        $result = array('fixed'=>0, 'skipped'=>0, 'errors'=>0, 'messages'=>array());
        $lock='codecart_db_modernizer_'.substr(hash('sha256',DB_DATABASE.'|'.DB_PREFIX),0,32);
        $lockEsc=$this->db->escape($lock);
        $acquired=false;
        $session=null;
        try {
            $acquired=!empty($this->db->query("SELECT GET_LOCK('".$lockEsc."',0) AS acquired")->row['acquired']);
            if (!$acquired) {
                $result['errors']=1;
                $result['messages'][]='Database schema maintenance is already running.';
                return $result;
            }
            $session=$this->db->query("SELECT @@SESSION.lock_wait_timeout AS lock_timeout, @@SESSION.sql_mode AS sql_mode")->row;
            $this->db->query("SET SESSION lock_wait_timeout=5");
            $modes=array_filter(explode(',',(string)$session['sql_mode']));
            $modes[]='STRICT_ALL_TABLES';
            $modes[]='NO_ENGINE_SUBSTITUTION';
            $this->db->query("SET SESSION sql_mode='".$this->db->escape(implode(',',array_unique($modes)))."'");
            return $this->repairUnderLock($limit, $allowLarge && PHP_SAPI === 'cli');
        } finally {
            if ($session!==null) {
                try { $this->db->query("SET SESSION lock_wait_timeout=".(int)$session['lock_timeout']); } catch (\Throwable $e) {}
                try { $this->db->query("SET SESSION sql_mode='".$this->db->escape((string)$session['sql_mode'])."'"); } catch (\Throwable $e) {}
            }
            if ($acquired) { try { $this->db->query("SELECT RELEASE_LOCK('".$lockEsc."')"); } catch (\Throwable $e) {} }
        }
    }

    private function repairUnderLock(int $limit, bool $allowLarge): array {
        $result=array('fixed'=>0,'skipped'=>0,'errors'=>0,'messages'=>array());
        $diff = $this->diff($limit);
        $blocked=array();
        $normalized=array();
        $attempts=0;
        // Limit DDL per web request, not simply the number of diagnostic rows.
        $maxAttempts=PHP_SAPI==='cli'?100:20;
        // Stop scheduling new web DDL before the PHP time budget is exhausted.
        // A running ALTER cannot be interrupted safely by this cooperative deadline.
        $maxExecution=(int)ini_get('max_execution_time');
        $deadline=PHP_SAPI==='cli'?INF:microtime(true)+($maxExecution>0?max(1,min(20,$maxExecution-10)):20);
        $modernizer=new DatabaseModernizer($this->registry);
        $tables = isset($this->expected['tables']) && is_array($this->expected['tables']) ? $this->expected['tables'] : array();

        foreach (($diff['issues'] ?? array()) as $issue) {
            if (empty($issue['fixable']) || ($issue['source'] ?? '') !== 'core') {
                $result['skipped']++;
                continue;
            }
            if (($issue['type'] ?? '') === 'database_default') {
                try {
                    $status = DatabaseDefaults::setCurrentDatabaseDefault($this->db);
                    if ($status === 'updated') {
                        $result['fixed']++;
                    } elseif ($status === 'already_utf8mb4') {
                        $result['skipped']++;
                    } else {
                        $result['errors']++;
                        $result['messages'][] = 'Database default: ' . $status;
                    }
                } catch (\Throwable $e) {
                    $result['errors']++;
                    $result['messages'][] = 'Database default update failed (' . (int)$e->getCode() . ')';
                }
                continue;
            }

            $base = isset($issue['table']) ? (string)$issue['table'] : '';
            if (!$this->safeIdentifier($base) || !isset($tables[$base])) {
                $result['errors']++;
                $result['messages'][] = 'Unsafe or unknown table: ' . $base;
                continue;
            }

            $table = DB_PREFIX . $base;
            $spec = $tables[$base];
            try {
                if (isset($blocked[$base])) { $result['skipped']++; continue; }
                if ($attempts >= $maxAttempts || microtime(true) >= $deadline) { $result['skipped']++; continue; }
                if (in_array($issue['type'],array('engine','charset','column_collation'),true)) {
                    if (isset($normalized[$base])) { continue; }
                    $attempts++;
                    $outcome=$modernizer->normalizeCoreTable($table,$spec,$allowLarge);
                    if ($outcome['changed']) { $normalized[$base]=true; $result['fixed']++; }
                    elseif ($outcome['reason']!=='already current') {
                        $blocked[$base]=true;
                        $result['skipped']++;
                        $result['messages'][]=$base.': '.$outcome['reason'];
                    }
                    continue;
                }

                // Re-read table metadata before each type or index change. Large tables
                // require the dedicated CLI maintenance procedure; never force DDL on web.
                $risk=$modernizer->coreRepairRisk($table,$allowLarge);
                if ($risk!=='') { $blocked[$base]=true; $result['skipped']++; $result['messages'][]=$base.': '.$risk; continue; }

                if ($issue['type'] === 'type') {
                    $column = isset($issue['column']) ? (string)$issue['column'] : '';
                    $expectedType = isset($spec['columns'][$column]['type']) ? (string)$spec['columns'][$column]['type'] : '';
                    $actualType = $this->getColumnType($table, $column);
                    if ($expectedType === '' || $actualType === '' || !$this->isSafeTypeWidening($expectedType, $actualType)) {
                        $result['skipped']++;
                        continue;
                    }
                    $definition = $this->safeTypeDefinition($expectedType);
                    $meta = $this->getColumnMeta($table, $column);
                    if ($definition === '' || !$meta) { $result['skipped']++; continue; }
                    $nullSql = strtoupper((string)$meta['IS_NULLABLE']) === 'NO' ? ' NOT NULL' : ' NULL';
                    $defaultSql = $this->buildColumnDefaultSql($meta);
                    if ($defaultSql === null) { $result['skipped']++; continue; }
                    $extra=trim((string)$meta['EXTRA']);
                    if ($extra!=='' && strtolower($extra)!=='auto_increment') { $result['skipped']++; continue; }
                    $extraSql=$extra!==''?' '.$extra:'';
                    $charsetSql='';
                    if (!empty($meta['COLLATION_NAME'])) {
                        if (!$this->safeIdentifier((string)$meta['CHARACTER_SET_NAME']) || !$this->safeIdentifier((string)$meta['COLLATION_NAME'])) { $result['skipped']++; continue; }
                        $charsetSql=' CHARACTER SET '.$meta['CHARACTER_SET_NAME'].' COLLATE '.$meta['COLLATION_NAME'];
                    }
                    $commentSql=" COMMENT '".$this->db->escape((string)($meta['COLUMN_COMMENT'] ?? ''))."'";
                    $attempts++;
                    $this->db->query("ALTER TABLE `" . $table . "` MODIFY `" . $column . "` " . $definition . $charsetSql . $nullSql . $defaultSql . $extraSql . $commentSql);
                    $result['fixed']++;
                    continue;
                }

                if ($issue['type'] === 'missing_index') {
                    $columns = array_filter(array_map('trim', explode(',', (string)($issue['column'] ?? ''))), static function ($value) { return $value !== ''; });
                    if (!$columns) { throw new \RuntimeException('Index columns are missing.'); }
                    $matched = null;
                    foreach (($spec['indexes'] ?? array()) as $indexSpec) {
                        if (!empty($indexSpec['unique'])) { continue; }
                        if (array_values($indexSpec['columns'] ?? array()) === array_values($columns)) { $matched = $indexSpec; break; }
                    }
                    if (!$matched) { $result['skipped']++; continue; }
                    foreach ($columns as $column) {
                        if (!$this->safeIdentifier($column) || !isset($spec['columns'][$column])) { throw new \RuntimeException('Invalid index column.'); }
                    }
                    $currentIndexes=array();
                    foreach ($this->db->query("SHOW INDEX FROM ".chr(96).$table.chr(96))->rows as $row) {
                        $n=(string)$row['Key_name'];
                        $currentIndexes[$n]['unique']=(int)$row['Non_unique']===0;
                        $currentIndexes[$n]['type']=strtoupper((string)$row['Index_type']);
                        $currentIndexes[$n]['usable']=strtoupper((string)($row['Visible']??'YES'))!=='NO' && strtoupper((string)($row['Ignored']??'NO'))!=='YES';
                        $currentIndexes[$n]['columns'][(int)$row['Seq_in_index']]=(string)$row['Column_name'];
                        $currentIndexes[$n]['prefixes'][(int)$row['Seq_in_index']]=$row['Sub_part']??null;
                    }
                    foreach ($currentIndexes as &$idx) { ksort($idx['columns']); ksort($idx['prefixes']); $idx['columns']=array_values($idx['columns']); $idx['prefixes']=array_values($idx['prefixes']); }
                    unset($idx);
                    if ($this->hasCompatibleIndex($currentIndexes,$matched)) { $result['skipped']++; continue; }
                    foreach ($currentIndexes as $idx) {
                        if (!$idx['usable']) {
                            $idx['usable']=true;
                            if ($this->hasCompatibleIndex(array($idx),$matched)) {
                                $result['skipped']++;
                                $result['messages'][]=$base.': Existing invisible/ignored index requires review.';
                                continue 2;
                            }
                        }
                    }
                    $baseName = preg_replace('/[^A-Za-z0-9_]+/', '_', implode('_', $columns));
                    $indexName = 'ccp_' . substr($baseName, 0, 38) . '_' . substr(sha1($base . ':' . implode(',', $columns)), 0, 8);
                    $quoted = array(); foreach ($columns as $column) { $quoted[] = '`' . $column . '`'; }
                    $attempts++;
                    $this->db->query("ALTER TABLE `" . $table . "` ADD INDEX `" . $indexName . "` (" . implode(',', $quoted) . ")");
                    $result['fixed']++;
                    continue;
                }

                $result['skipped']++;
            } catch (\Throwable $e) {
                $blocked[$base]=true;
                $result['errors']++;
                $result['messages'][] = $base . ': ' . $e->getMessage();
            }
        }

        $result['remaining']=$this->diff($limit)['summary'];
        return $result;
    }

    private function issue(array &$issues,int $limit,string $type,string $table,string $column,string $message,string $severity='warning',string $source='core',bool $fixable=false): void {
        $this->severityCounts[$severity]++;
        if (count($issues) < $limit) { $issues[]=array('type'=>$type,'table'=>$table,'column'=>$column,'message'=>$message,'severity'=>$severity,'source'=>$source,'fixable'=>$fixable); }
    }

    private function safeIdentifier(string $identifier): bool {
        return $identifier !== '' && (bool)preg_match('/^[A-Za-z0-9_]+$/', $identifier);
    }

    private function compatibleType(string $expected,string $actual): bool {
        $e=strtolower(preg_replace('/\s+/', '', $expected));
        $a=strtolower(preg_replace('/\s+/', '', $actual));
        if ($e===$a) return true;
        $e=preg_replace('/^(tinyint|smallint|mediumint|int|bigint)\(\d+\)/','$1',$e);
        $a=preg_replace('/^(tinyint|smallint|mediumint|int|bigint)\(\d+\)/','$1',$a);
        if ($e===$a) return true;
        if (preg_match('/^varchar\((\d+)\)(.*)$/',$e,$em) && preg_match('/^varchar\((\d+)\)(.*)$/',$a,$am)) {
            return (int)$am[1] >= (int)$em[1] && $am[2] === $em[2];
        }
        if (preg_match('/^decimal\((\d+),(\d+)\)(.*)$/',$e,$em) && preg_match('/^decimal\((\d+),(\d+)\)(.*)$/',$a,$am)) {
            return ((int)$am[1]-(int)$am[2]) >= ((int)$em[1]-(int)$em[2]) && (int)$am[2] >= (int)$em[2] && $am[3] === $em[3];
        }
        $textRank=array('tinytext'=>1,'text'=>2,'mediumtext'=>3,'longtext'=>4);
        return isset($textRank[$e],$textRank[$a]) && $textRank[$a] >= $textRank[$e];
    }

    private function isSafeTypeWidening(string $expected,string $actual): bool {
        $e=strtolower(preg_replace('/\s+/', '', $expected));
        $a=strtolower(preg_replace('/\s+/', '', $actual));
        if (preg_match('/^varchar\((\d+)\)(.*)$/',$e,$em) && preg_match('/^varchar\((\d+)\)(.*)$/',$a,$am)) {
            return $am[2] === $em[2] && (int)$em[1] > (int)$am[1];
        }
        $rank=array('tinyint'=>1,'smallint'=>2,'mediumint'=>3,'int'=>4,'bigint'=>5);
        if (preg_match('/^(tinyint|smallint|mediumint|int|bigint)(?:\(\d+\))?(unsigned)?$/',$e,$em) && preg_match('/^(tinyint|smallint|mediumint|int|bigint)(?:\(\d+\))?(unsigned)?$/',$a,$am)) {
            return ($em[2]??'')===($am[2]??'') && $rank[$em[1]]>$rank[$am[1]];
        }
        if (preg_match('/^decimal\((\d+),(\d+)\)(unsigned)?$/',$e,$em) && preg_match('/^decimal\((\d+),(\d+)\)(unsigned)?$/',$a,$am)) {
            return ($em[3]??'')===($am[3]??'') && (int)$em[2]>=(int)$am[2] && ((int)$em[1]-(int)$em[2])>=((int)$am[1]-(int)$am[2]);
        }
        $textRank=array('tinytext'=>1,'text'=>2,'mediumtext'=>3,'longtext'=>4);
        return isset($textRank[$e],$textRank[$a]) && $textRank[$e] > $textRank[$a];
    }

    private function safeTypeDefinition(string $expected): string {
        $normalized=strtolower(preg_replace('/\s+/', '', $expected));
        if (preg_match('/^(varchar\(\d+\)|tinytext|text|mediumtext|longtext)$/D',$normalized)) return strtoupper($normalized);
        if (preg_match('/^((?:tinyint|smallint|mediumint|int|bigint)(?:\(\d+\))?|decimal\(\d+,\d+\))(unsigned)?$/D',$normalized,$m)) return strtoupper($m[1]).(!empty($m[2])?' UNSIGNED':'');
        return '';
    }

    private function getColumnType(string $table,string $column): string {
        if (!$this->safeIdentifier($table) || !$this->safeIdentifier($column)) return '';
        $dbName=defined('DB_DATABASE') ? DB_DATABASE : '';
        $q=$this->db->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='".$this->db->escape($dbName)."' AND TABLE_NAME='".$this->db->escape($table)."' AND COLUMN_NAME='".$this->db->escape($column)."' LIMIT 1");
        return $q->num_rows ? (string)$q->row['COLUMN_TYPE'] : '';
    }

    private function getColumnMeta(string $table,string $column): array {
        if (!$this->safeIdentifier($table) || !$this->safeIdentifier($column)) return array();
        $dbName=defined('DB_DATABASE') ? DB_DATABASE : '';
        $q=$this->db->query("SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, COLUMN_DEFAULT IS NULL AS DEFAULT_IS_NULL, EXTRA, CHARACTER_SET_NAME, COLLATION_NAME, COLUMN_COMMENT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='".$this->db->escape($dbName)."' AND TABLE_NAME='".$this->db->escape($table)."' AND COLUMN_NAME='".$this->db->escape($column)."' LIMIT 1");
        return $q->num_rows ? $q->row : array();
    }

    private function buildColumnDefaultSql(array $meta): ?string {
        if (!array_key_exists('COLUMN_DEFAULT', $meta)) return '';
        if (!empty($meta['DEFAULT_IS_NULL'])) return '';

        $raw = (string)$meta['COLUMN_DEFAULT'];
        if ($raw === '') {
            return $this->isMariaDb() ? null : " DEFAULT ''";
        }

        if ($this->isMariaDb()) {
            if (strcasecmp($raw, 'NULL') === 0) return ' DEFAULT NULL';

            // Do not guess the server's escaping of complex default literals.
            if (strpos($raw, chr(92)) !== false) { return null; }
            $length = strlen($raw);
            if ($length >= 2 && $raw[0] === "'" && $raw[$length - 1] === "'") {
                $value = substr($raw, 1, -1);
                $value = str_replace("''", "'", $value);
                return " DEFAULT '" . $this->db->escape($value) . "'";
            }

            if (preg_match('/^-?[0-9]+(?:\.[0-9]+)?$/D',$raw)) { return ' DEFAULT '.$raw; }
            // Expressions/default functions are intentionally not reconstructed by the safe fixer.
            return null;
        }

        return " DEFAULT '" . $this->db->escape($raw) . "'";
    }

    private function isMariaDb(): bool {
        if ($this->mariaDb !== null) return $this->mariaDb;
        try {
            $q = $this->db->query("SELECT VERSION() AS version");
            $version = $q->num_rows ? (string)$q->row['version'] : '';
            $this->mariaDb = stripos($version, 'mariadb') !== false;
        } catch (\Throwable $e) {
            $this->mariaDb = false;
        }
        return $this->mariaDb;
    }

    private function hasCompatibleIndex(array $actualIndexes,array $expected): bool {
        $cols=array_values($expected['columns'] ?? array());
        $unique=!empty($expected['unique']);
        foreach ($actualIndexes as $actual) {
            if (($actual['type'] ?? 'BTREE') !== 'BTREE' || !($actual['usable'] ?? true)) continue;
            $actualCols=array_values($actual['columns']);
            if ($unique && (empty($actual['unique']) || $actualCols !== $cols)) continue;
            if (array_slice($actualCols,0,count($cols)) !== $cols) continue;
            $prefixes=array_slice($actual['prefixes'] ?? array(),0,count($cols));
            if (array_filter($prefixes,static function($part){return $part!==null && (int)$part>0;})) continue;
            return true;
        }
        return false;
    }
}
