<?php
namespace CodeCart\Core;

class DatabaseModernizer {
    private $db;
    private $log;
    private $config;
    private $collation = 'utf8mb4_unicode_ci';

    public function __construct($registry) {
        $this->db = $registry->get('db');
        $this->log = $registry->get('log');
        $this->config = $registry->get('config');
    }

    // A binary or case/accent-sensitive Unicode collation is a deliberate
    // comparison contract, not an outdated encoding. Never flatten it to _ci.
    public static function requiresCollationUpgrade(string $collation, string $table = ''): bool {
        $collation = strtolower($collation);
        if ($collation === '' || $collation === 'utf8mb4_unicode_ci') { return false; }
        // Older BlackBox installations inherited the server's utf8mb4 default.
        if ($table !== '' && str_starts_with($collation, 'utf8mb4_') &&
            in_array($table, [DB_PREFIX . 'blackbox_check', DB_PREFIX . 'blackbox_report', DB_PREFIX . 'blackbox_worker'], true)) {
            return false;
        }
        return !(str_starts_with($collation, 'utf8mb4_') && (
            str_ends_with($collation, '_bin') || str_ends_with($collation, '_cs') || str_contains($collation, '_as_')
        ));
    }

    /** Exact ASCII hash-key contract; caller restricts table names to this store. */
    public static function intentionalAsciiKeyCondition(): string {
        $name = "SUBSTRING(TABLE_NAME, " . (strlen(defined('DB_PREFIX') ? DB_PREFIX : '') + 1) . ")";
        return "(CHARACTER_SET_NAME = 'ascii' AND COLLATION_NAME = 'ascii_bin' AND DATA_TYPE = 'char' AND CHARACTER_MAXIMUM_LENGTH = 64 AND "
            . "(($name = 'blackbox_check' AND COLUMN_NAME = 'phone_key') OR ($name = 'blackbox_report' AND COLUMN_NAME = 'report_key')))";
    }

    /** Single metadata predicate for CLI, admin and migration warnings. */
    public static function legacyColumnCondition(bool $strict = false): string {
        if ($strict) {
            return "CHARACTER_SET_NAME IS NOT NULL AND (CHARACTER_SET_NAME <> 'utf8mb4' OR COLLATION_NAME <> 'utf8mb4_unicode_ci')";
        }
        // All callers already restrict TABLE_NAME to the current store prefix.
        $name = "SUBSTRING(TABLE_NAME, " . (strlen(defined('DB_PREFIX') ? DB_PREFIX : '') + 1) . ")";
        $compatible = self::intentionalAsciiKeyCondition()
            . " OR (CHARACTER_SET_NAME = 'utf8mb4' AND (($name = 'blackbox_check' AND COLUMN_NAME IN ('state','details_json')) OR ($name = 'blackbox_report' AND COLUMN_NAME = 'state')))";
        return "CHARACTER_SET_NAME IS NOT NULL AND NOT ($compatible) AND (CHARACTER_SET_NAME <> 'utf8mb4' OR (COLLATION_NAME <> 'utf8mb4_unicode_ci' AND (LEFT(COLLATION_NAME, 8) <> 'utf8mb4_' OR (RIGHT(COLLATION_NAME, 4) <> '_bin' AND RIGHT(COLLATION_NAME, 3) <> '_cs' AND LOCATE('_as_', COLLATION_NAME) = 0))))";
    }

    private function hasSensitiveTextColumns(string $table): bool {
        $q = $this->db->query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $this->db->escape($this->identifier($table)) . "' AND CHARACTER_SET_NAME IS NOT NULL AND (RIGHT(COLLATION_NAME, 4) = '_bin' OR RIGHT(COLLATION_NAME, 3) = '_cs' OR LOCATE('_as_', COLLATION_NAME) > 0) LIMIT 1");
        return !empty($q->num_rows);
    }

    public function preflight($includeThirdParty = true) {
        $server = $this->serverInfo();
        $capabilities = $this->capabilities($server);
        $tables = $this->tables((bool)$includeThirdParty);
        $summary = array('total' => count($tables), 'engine' => 0, 'charset' => 0, 'legacy_columns' => 0, 'skipped' => 0, 'large' => 0, 'fulltext' => 0, 'foreign_keys' => 0, 'blocked' => 0, 'bytes' => 0);
        $items = array();

        foreach ($tables as $row) {
            $engine = strtoupper((string)$row['ENGINE']);
            $collation = strtolower((string)$row['TABLE_COLLATION']);
            $bytes = (int)$row['DATA_LENGTH'] + (int)$row['INDEX_LENGTH'];
            $needsEngine = $engine !== 'INNODB';
            $legacyColumns = $this->legacyTextColumns((string)$row['TABLE_NAME']);
            $needsCharset = self::requiresCollationUpgrade($collation, (string)$row['TABLE_NAME']) || count($legacyColumns) > 0;
            $supported = in_array($engine, array('INNODB', 'MYISAM', 'ARIA'), true);
            $fulltext = $this->hasFulltext((string)$row['TABLE_NAME']);
            $foreignKeys = $this->foreignKeyCount((string)$row['TABLE_NAME']);
            $risks = $this->conversionRisks((string)$row['TABLE_NAME'], $fulltext, $foreignKeys, $capabilities, $needsCharset);

            if ($needsEngine) $summary['engine']++;
            if ($needsCharset) $summary['charset']++;
            $summary['legacy_columns'] += count($legacyColumns);
            if (!$supported) $summary['skipped']++;
            if ($bytes >= 268435456) $summary['large']++;
            if ($fulltext) $summary['fulltext']++;
            if ($foreignKeys > 0) $summary['foreign_keys']++;
            if (!empty($risks)) $summary['blocked']++;
            $summary['bytes'] += $bytes;

            if ($needsEngine || $needsCharset) {
                $items[] = array(
                    'table' => (string)$row['TABLE_NAME'],
                    'engine' => $engine,
                    'collation' => (string)$row['TABLE_COLLATION'],
                    'size_bytes' => $bytes,
                    'row_format' => isset($row['ROW_FORMAT']) ? (string)$row['ROW_FORMAT'] : '',
                    'fulltext' => $fulltext,
                    'foreign_keys' => $foreignKeys,
                    'needs_engine' => $needsEngine,
                    'needs_charset' => $needsCharset,
                    'legacy_columns' => $legacyColumns,
                    'supported' => $supported,
                    'risks' => $risks
                );
            }
        }

        return array(
            'server' => $server,
            'capabilities' => $capabilities,
            'target' => array('engine' => 'InnoDB', 'row_format' => 'DYNAMIC', 'charset' => 'utf8mb4', 'collation' => $this->collation),
            'summary' => $summary,
            'tables' => $items,
            'backup_required' => true,
            'include_third_party' => (bool)$includeThirdParty
        );
    }

    /**
     * @param bool $includeLarge convert tables >= 256 MB (CLI only by policy)
     * @param int  $limit        0 = all tables; N = stop after N converted tables (web batches)
     */
    public function migrate($includeLarge = false, $limit = 0, $includeThirdParty = true) {
        $limit = max(0, (int)$limit);
        $lock = 'codecart_db_modernizer_' . substr(hash('sha256', DB_DATABASE . '|' . DB_PREFIX), 0, 32);
        $acquired = false;
        $result = array('changed' => array(), 'skipped' => array(), 'errors' => array());
        $server = $this->serverInfo();
        $capabilities = $this->capabilities($server);

        try {
            $q = $this->db->query("SELECT GET_LOCK('" . $this->db->escape($lock) . "', 0) AS acquired");
            $acquired = !empty($q->row['acquired']);
            if (!$acquired) {
                return array('changed' => array(), 'skipped' => array(), 'errors' => array(array('table' => '', 'error' => 'Database modernization is already running.')));
            }

            foreach ($this->tables((bool)$includeThirdParty) as $row) {
                $table = (string)$row['TABLE_NAME'];
                $engine = strtoupper((string)$row['ENGINE']);
                $collation = strtolower((string)$row['TABLE_COLLATION']);
                $bytes = (int)$row['DATA_LENGTH'] + (int)$row['INDEX_LENGTH'];
                $supported = in_array($engine, array('INNODB', 'MYISAM', 'ARIA'), true);
                $needsEngine = $engine !== 'INNODB';
                $needsCharset = self::requiresCollationUpgrade($collation, $table) || count($this->legacyTextColumns($table)) > 0;

                if (!$needsEngine && !$needsCharset) {
                    continue;
                }
                if (!$supported) {
                    $result['skipped'][] = array('table' => $table, 'reason' => 'Unsupported storage engine ' . $engine);
                    continue;
                }
                if (!$includeLarge && $bytes >= 268435456) {
                    $result['skipped'][] = array('table' => $table, 'reason' => 'Large table requires --large', 'size_bytes' => $bytes);
                    continue;
                }

                $fulltext = $this->hasFulltext($table);
                $foreignKeys = $this->foreignKeyCount($table);
                $risks = $this->conversionRisks($table, $fulltext, $foreignKeys, $capabilities, $needsCharset);
                if (!empty($risks)) {
                    $result['skipped'][] = array('table' => $table, 'reason' => 'Preflight blocker', 'risks' => $risks);
                    continue;
                }

                try {
                    $clauses = array();
                    if ($needsEngine) {
                        $clauses[] = 'ENGINE=InnoDB';
                    }
                    $clauses[] = 'ROW_FORMAT=DYNAMIC';
                    if ($needsCharset) {
                        $clauses[] = 'CONVERT TO CHARACTER SET utf8mb4 COLLATE ' . $this->collation;
                    }
                    // Keep engine, row format and charset changes in one DDL statement.
                    $this->db->query("ALTER TABLE `" . $this->identifier($table) . "` " . implode(', ', $clauses));
                    $result['changed'][] = $table;
                    if ($limit > 0 && count($result['changed']) >= $limit) {
                        break;
                    }
                } catch (\Throwable $e) {
                    $result['errors'][] = array('table' => $table, 'error' => $e->getMessage());
                    if ($this->log) {
                        $this->log->write('CodeCart PRO DB modernization failed for ' . $table . ': ' . $e->getMessage());
                    }
                }
            }
        } finally {
            if ($acquired) {
                try { $this->db->query("SELECT RELEASE_LOCK('" . $this->db->escape($lock) . "')"); } catch (\Throwable $e) {}
            }
        }

        $result['preflight_after'] = $this->preflight((bool)$includeThirdParty)['summary'];
        // The global warning must remain until *all* prefixed tables are modernized,
        // even if this request intentionally excluded third-party extensions.
        $allTables = $includeThirdParty ? $result['preflight_after'] : $this->preflight(true)['summary'];
        $required = ((int)$allTables['engine'] > 0 || (int)$allTables['charset'] > 0) ? 1 : 0;
        $this->saveRequiredFlag($required);
        return $result;
    }

    /** Conservative guard for the explicit, backup-confirmed core repair action. */
    public function coreRepairRisk(string $table,bool $allowLarge=false): string {
        $name=$this->identifier($table);
        $q=$this->db->query("SELECT ENGINE, DATA_LENGTH, INDEX_LENGTH FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' AND TABLE_NAME='".$this->db->escape($name)."' LIMIT 1");
        if (!$q->num_rows) { return 'Table unavailable'; }
        $row=$q->row;
        if (!in_array(strtoupper((string)$row['ENGINE']),array('INNODB','MYISAM','ARIA'),true)) { return 'Unsupported engine'; }
        if ((int)$row['DATA_LENGTH']+(int)$row['INDEX_LENGTH'] >=67108864 && !($allowLarge && PHP_SAPI==='cli')) { return 'Large table; use supervised CLI migration'; }
        if ($this->foreignKeyCount($name)>0) { return 'Foreign keys require coordinated migration'; }
        return '';
    }

    /** Normalize only a known core table. Never rewrite custom text columns implicitly. */
    public function normalizeCoreTable(string $table,array $spec,bool $allowLarge=false): array {
        $name=$this->identifier($table);
        $out=array('changed'=>false,'reason'=>$this->coreRepairRisk($name,$allowLarge));
        if ($out['reason']!=='') { return $out; }
        if (($spec['engine']??'')!=='InnoDB' || ($spec['charset']??'')!=='utf8mb4' || ($spec['collation']??'utf8mb4_unicode_ci')!==$this->collation) { $out['reason']='Unsupported target schema'; return $out; }
        $q=$this->db->query("SELECT ENGINE,TABLE_COLLATION FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".$this->db->escape($name)."' LIMIT 1");
        $needsEngine=strtoupper((string)$q->row['ENGINE'])!=='INNODB';
        $needsCharset=strtolower((string)$q->row['TABLE_COLLATION'])!==$this->collation || count($this->legacyTextColumns($name, true))>0;
        if (!$needsEngine && !$needsCharset) { $out['reason']='already current'; return $out; }
        if ($needsCharset) {
            $cols=$this->db->query("SELECT COLUMN_NAME,COLLATION_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".$this->db->escape($name)."' AND CHARACTER_SET_NAME IS NOT NULL");
            foreach ($cols->rows as $col) {
                if (!isset($spec['columns'][$col['COLUMN_NAME']]) && strtolower((string)$col['COLLATION_NAME'])!==$this->collation) {
                    $out['reason']='Custom text column requires explicit modernization: '.$col['COLUMN_NAME'];
                    return $out;
                }
            }
        }
        $risks=$this->conversionRisks($name,$this->hasFulltext($name),0,$this->capabilities($this->serverInfo()),$needsCharset);
        if ($risks) { $out['reason']=implode('; ',$risks); return $out; }
        $clauses=array();
        if ($needsEngine) { $clauses[]='ENGINE=InnoDB'; }
        $clauses[]='ROW_FORMAT=DYNAMIC';
        if ($needsCharset) { $clauses[]='CONVERT TO CHARACTER SET utf8mb4 COLLATE '.$this->collation; }
        $this->db->query("ALTER TABLE ".chr(96).$name.chr(96)." ".implode(', ',$clauses));
        return array('changed'=>true,'reason'=>'');
    }

    private function tables($includeThirdParty = true) {
        $q = $this->db->query("SELECT TABLE_NAME, ENGINE, TABLE_COLLATION, ROW_FORMAT, TABLE_ROWS, DATA_LENGTH, INDEX_LENGTH FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' AND LEFT(TABLE_NAME, " . (int)strlen(DB_PREFIX) . ") = '" . $this->db->escape(DB_PREFIX) . "' ORDER BY TABLE_NAME ASC");
        if ($includeThirdParty) {
            return $q->rows;
        }
        $file = DIR_SYSTEM . 'config/codecart_schema.json';
        $schema = is_file($file) ? json_decode((string)file_get_contents($file), true) : array();
        $expected = isset($schema['tables']) && is_array($schema['tables']) ? array_fill_keys(array_map(static function ($name) { return DB_PREFIX . $name; }, array_keys($schema['tables'])), true) : array();
        return array_values(array_filter($q->rows, static function ($row) use ($expected) {
            return isset($expected[(string)$row['TABLE_NAME']]);
        }));
    }

    private function legacyTextColumns($table, bool $strict = false) {
        $name = $this->identifier($table);
        $q = $this->db->query("SELECT COLUMN_NAME, CHARACTER_SET_NAME, COLLATION_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $this->db->escape($name) . "' AND " . self::legacyColumnCondition($strict) . " ORDER BY ORDINAL_POSITION");
        return array_map(static function ($row) {
            return array('column' => (string)$row['COLUMN_NAME'], 'charset' => (string)$row['CHARACTER_SET_NAME'], 'collation' => (string)$row['COLLATION_NAME']);
        }, $q->rows);
    }

    private function hasFulltext($table) {
        $q = $this->db->query("SHOW INDEX FROM `" . $this->identifier($table) . "`");
        foreach ($q->rows as $row) {
            if (strtoupper((string)$row['Index_type']) === 'FULLTEXT') return true;
        }
        return false;
    }


    private function foreignKeyCount($table) {
        $q = $this->db->query("SELECT COUNT(*) AS total FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL AND (TABLE_NAME = '" . $this->db->escape($table) . "' OR REFERENCED_TABLE_NAME = '" . $this->db->escape($table) . "')");
        return isset($q->row['total']) ? (int)$q->row['total'] : 0;
    }

    private function capabilities(array $server) {
        $maxIndexBytes = 3072;
        $largePrefix = null;
        $dynamicRowFormat = true;

        try {
            $q = $this->db->query("SHOW VARIABLES LIKE 'innodb_large_prefix'");
            if ($q->num_rows) {
                $value = strtoupper((string)$q->row['Value']);
                $largePrefix = in_array($value, array('1', 'ON', 'TRUE'), true);
                if (!$largePrefix) {
                    $maxIndexBytes = 767;
                }
            }
        } catch (\Throwable $e) {
            // New MySQL/MariaDB versions removed this legacy variable and support large prefixes by default.
        }


        try {
            $q = $this->db->query("SHOW VARIABLES LIKE 'innodb_file_format'");
            if ($q->num_rows) {
                $format = strtoupper((string)$q->row['Value']);
                if ($format !== '' && $format !== 'BARRACUDA') {
                    $dynamicRowFormat = false;
                }
            }
        } catch (\Throwable $e) {
            // Modern MySQL/MariaDB no longer expose this legacy variable.
        }

        $vendor = stripos((string)$server['version'], 'mariadb') !== false || stripos((string)$server['comment'], 'mariadb') !== false ? 'MariaDB' : 'MySQL';
        $version = preg_replace('/[^0-9.].*$/', '', (string)$server['version']);
        $innoDbFulltext = true;
        if ($vendor === 'MySQL' && $version !== '' && version_compare($version, '5.6.0', '<')) {
            $innoDbFulltext = false;
        }
        if ($vendor === 'MariaDB' && $version !== '' && version_compare($version, '10.0.5', '<')) {
            $innoDbFulltext = false;
        }

        return array(
            'vendor' => $vendor,
            'version' => $version,
            'innodb_large_prefix' => $largePrefix,
            'max_index_bytes' => $maxIndexBytes,
            'innodb_fulltext' => $innoDbFulltext,
            'dynamic_row_format' => $dynamicRowFormat
        );
    }

    private function conversionRisks($table, $hasFulltext, $foreignKeys, array $capabilities, bool $needsCharset = false) {
        $risks = array();
        if ($needsCharset && $this->hasSensitiveTextColumns($table)) {
            $risks[] = 'Case-sensitive or accent-sensitive text columns require a collation-preserving migration; bulk conversion is unsafe.';
        }

        if ($hasFulltext && empty($capabilities['innodb_fulltext'])) {
            $risks[] = 'Server does not support FULLTEXT indexes on InnoDB.';
        }

        if (empty($capabilities['dynamic_row_format'])) {
            $risks[] = 'Server configuration does not safely support InnoDB ROW_FORMAT=DYNAMIC.';
        }

        if ((int)$foreignKeys > 0) {
            $risks[] = 'Table participates in foreign keys; coordinated charset/engine migration is required.';
        }

        $limit = isset($capabilities['max_index_bytes']) ? (int)$capabilities['max_index_bytes'] : 3072;
        $q = $this->db->query("SELECT s.INDEX_NAME, s.SEQ_IN_INDEX, s.COLUMN_NAME, s.SUB_PART, s.INDEX_TYPE, c.DATA_TYPE, c.CHARACTER_MAXIMUM_LENGTH, c.CHARACTER_OCTET_LENGTH FROM INFORMATION_SCHEMA.STATISTICS s LEFT JOIN INFORMATION_SCHEMA.COLUMNS c ON c.TABLE_SCHEMA = s.TABLE_SCHEMA AND c.TABLE_NAME = s.TABLE_NAME AND c.COLUMN_NAME = s.COLUMN_NAME WHERE s.TABLE_SCHEMA = DATABASE() AND s.TABLE_NAME = '" . $this->db->escape($table) . "' ORDER BY s.INDEX_NAME, s.SEQ_IN_INDEX");
        $indexes = array();

        foreach ($q->rows as $row) {
            $type = strtoupper((string)$row['INDEX_TYPE']);
            if ($type === 'FULLTEXT' || $type === 'SPATIAL') {
                continue;
            }
            $name = (string)$row['INDEX_NAME'];
            $dataType = strtolower((string)$row['DATA_TYPE']);
            $subPart = $row['SUB_PART'] !== null ? (int)$row['SUB_PART'] : 0;
            $chars = $subPart > 0 ? $subPart : (int)$row['CHARACTER_MAXIMUM_LENGTH'];

            if (in_array($dataType, array('char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext', 'enum', 'set'), true)) {
                $bytes = $chars > 0 ? $chars * 4 : 0; // Target is utf8mb4: up to four bytes per character.
            } elseif (in_array($dataType, array('binary', 'varbinary', 'tinyblob', 'blob', 'mediumblob', 'longblob'), true)) {
                $bytes = $subPart > 0 ? $subPart : (int)$row['CHARACTER_OCTET_LENGTH'];
            } else {
                $bytes = $this->numericIndexBytes($dataType);
            }

            if (!isset($indexes[$name])) {
                $indexes[$name] = 0;
            }
            $indexes[$name] += $bytes;
        }

        foreach ($indexes as $name => $bytes) {
            if ($bytes > $limit) {
                $risks[] = 'Index ' . $name . ' may require ' . $bytes . ' bytes after utf8mb4 conversion; server limit is ' . $limit . ' bytes.';
            }
        }

        return $risks;
    }

    private function numericIndexBytes($dataType) {
        $sizes = array(
            'tinyint' => 1, 'smallint' => 2, 'mediumint' => 3, 'int' => 4, 'integer' => 4,
            'bigint' => 8, 'float' => 4, 'double' => 8, 'real' => 8, 'date' => 3,
            'datetime' => 8, 'timestamp' => 4, 'time' => 3, 'year' => 1, 'decimal' => 16, 'numeric' => 16,
            'bit' => 8, 'bool' => 1, 'boolean' => 1
        );
        return isset($sizes[$dataType]) ? $sizes[$dataType] : 16;
    }

    private function serverInfo() {
        $q = $this->db->query("SELECT VERSION() AS version, @@version_comment AS comment");
        return array('version' => isset($q->row['version']) ? (string)$q->row['version'] : '', 'comment' => isset($q->row['comment']) ? (string)$q->row['comment'] : '');
    }

    private function identifier($name) {
        if (!preg_match('/^[A-Za-z0-9_]+$/', (string)$name)) {
            throw new \RuntimeException('Unsafe table identifier.');
        }
        return (string)$name;
    }

    private function saveRequiredFlag($required) {
        $required = (int)$required ? 1 : 0;
        $q = $this->db->query("SELECT setting_id FROM `" . DB_PREFIX . "setting` WHERE store_id = '0' AND `key` = 'codecart_db_modernization_required' LIMIT 1");
        if ($q->num_rows) {
            $this->db->query("UPDATE `" . DB_PREFIX . "setting` SET code = 'codecart_core', value = '" . $required . "', serialized = '0' WHERE setting_id = '" . (int)$q->row['setting_id'] . "'");
        } else {
            $this->db->query("INSERT INTO `" . DB_PREFIX . "setting` SET store_id = '0', code = 'codecart_core', `key` = 'codecart_db_modernization_required', value = '" . $required . "', serialized = '0'");
        }
        if ($this->config) {
            $this->config->set('codecart_db_modernization_required', $required);
        }
    }
}
