<?php
namespace CodeCart\Core;

/** Read-only detection of legacy modules competing with native language URLs. */
final class LanguagePrefixConflict {
    public static function isLegacyTitle(string $title): bool {
        $title = mb_strtolower(trim(strip_tags(html_entity_decode($title, ENT_QUOTES, 'UTF-8'))), 'UTF-8');
        $title = preg_replace('/\s+/u', ' ', $title) ?? $title;
        return in_array($title, array(
            'мовна папка в url', 'мовна папка у url', 'мовний префікс в url', 'мовний префікс у url',
            'языковая папка в url', 'языковой префикс в url',
            'language folder in url', 'language prefix in url', 'language folder in the url', 'language prefix in the url'
        ), true);
    }

    public function enabledCount($db): int {
        $prefixes = $db->query("SELECT language_id FROM `" . DB_PREFIX . "language` WHERE status='1' AND TRIM(url_prefix) <> '' LIMIT 1");
        if (!$prefixes->num_rows) { return 0; }

        // Same status setting as the native extension list; deduplicate stores.
        $rows = $db->query("SELECT DISTINCT e.code FROM `" . DB_PREFIX . "extension` e JOIN `" . DB_PREFIX . "setting` s ON s.`key`=CONCAT('module_', e.code, '_status') WHERE e.type='module' AND s.value='1' AND s.serialized='0'");
        $count = 0;
        foreach ($rows->rows as $row) {
            $code = (string)($row['code'] ?? '');
            if (!preg_match('/^[a-zA-Z0-9_-]+$/D', $code)) { continue; }
            // Never execute third-party language PHP to discover its heading.
            foreach (array('uk-ua', 'ru-ru', 'en-gb') as $locale) {
                $file = DIR_APPLICATION . 'language/' . $locale . '/extension/module/' . $code . '.php';
                if (!is_file($file) || !is_readable($file)) { continue; }
                $source = file_get_contents($file, false, null, 0, 65536);
                if (!is_string($source)) { continue; }
                if (preg_match('~\$_\s*\[\s*[\'"]heading_title[\'"]\s*\]\s*=\s*([\'"])(.*?)\1\s*;~us', $source, $match)
                    && self::isLegacyTitle($match[2])) {
                    $count++;
                    break;
                }
            }
        }
        return $count;
    }
}
