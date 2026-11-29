<?php
require_once dirname(__DIR__) . '/upload/system/library/codecart/src/LanguagePrefixConflict.php';

use CodeCart\Core\LanguagePrefixConflict;

function expectConflict($condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}

$root = sys_get_temp_dir() . '/cc-prefix-' . bin2hex(random_bytes(8));
define('DIR_APPLICATION', $root . '/');
define('DB_PREFIX', 'test_');
$dir = DIR_APPLICATION . 'language/uk-ua/extension/module/';
mkdir($dir, 0700, true);
$files = array('legacy.php', 'normal.php');
try {
    file_put_contents($dir . 'legacy.php', '<?php $_["heading_title"] = "Мовна папка в URL"; throw new RuntimeException("must not execute");');
    file_put_contents($dir . 'normal.php', '<?php $_["heading_title"] = "Звичайний модуль";');
    $db = new class {
        public bool $prefix = true;
        public array $active = array('legacy', 'normal', '../unsafe');
        public int $calls = 0;
        public function query(string $sql): object {
            $this->calls++;
            if (strpos($sql, 'test_language') !== false) {
                return (object)array('num_rows' => (int)$this->prefix);
            }
            expectConflict(strpos($sql, "s.value='1'") !== false && strpos($sql, "e.type='module'") !== false, 'Active installed modules only');
            return (object)array('rows' => array_map(static fn($code) => array('code' => $code), $this->active));
        }
    };
    $checker = new LanguagePrefixConflict();
    expectConflict($checker->enabledCount($db) === 1, 'Legacy title detected without executing PHP');
    $db->active = array('normal');
    expectConflict($checker->enabledCount($db) === 0, 'Disabled legacy module does not warn');
    $db->active = array('legacy');
    $db->prefix = false;
    $before = $db->calls;
    expectConflict($checker->enabledCount($db) === 0 && $db->calls === $before + 1, 'Native prefixes disabled');
    expectConflict(LanguagePrefixConflict::isLegacyTitle('Языковая папка в URL'), 'Russian locale');
    expectConflict(LanguagePrefixConflict::isLegacyTitle('Language folder in URL'), 'English locale');
    expectConflict(!LanguagePrefixConflict::isLegacyTitle('Language switcher'), 'Unrelated module not flagged');
    echo "Language prefix conflict checks passed.\n";
} finally {
    foreach ($files as $file) { unlink($dir . $file); }
    foreach (array($dir, dirname($dir), dirname(dirname($dir)), dirname(dirname(dirname($dir))), $root) as $folder) {
        if (is_dir($folder)) { rmdir($folder); }
    }
}
