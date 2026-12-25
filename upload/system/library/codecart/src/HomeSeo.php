<?php
namespace CodeCart\Core;

/** Store-specific homepage metadata and canonical language roots. */
final class HomeSeo {
    private const LIMITS = array('meta_title' => 255, 'meta_description' => 1000, 'meta_keyword' => 4000);

    public static function meta($config, int $languageId): array {
        $localized = $config->get('config_home_meta_localized');
        $row = is_array($localized) && isset($localized[$languageId]) && is_array($localized[$languageId]) ? $localized[$languageId] : array();
        $result = array();
        foreach (self::LIMITS as $field => $limit) {
            $value = isset($row[$field]) && is_string($row[$field]) ? trim($row[$field]) : '';
            $legacy = $config->get('config_' . $field);
            $result[$field] = $value !== '' ? $value : (is_scalar($legacy) ? (string)$legacy : '');
        }
        return $result;
    }

    public static function sanitize($input, $existing, array $allowedIds): array {
        $result = array();
        foreach (is_array($existing) ? $existing : array() as $id => $row) {
            if (filter_var($id, FILTER_VALIDATE_INT, array('options' => array('min_range' => 1))) !== false && is_array($row)) {
                $result[(int)$id] = self::sanitizeRow($row);
            }
        }
        if (!is_array($input)) { return $result; }
        foreach (array_unique(array_map('intval', $allowedIds)) as $id) {
            if ($id > 0 && isset($input[$id]) && is_array($input[$id])) {
                $result[$id] = self::sanitizeRow(array_replace($result[$id] ?? array(), $input[$id]));
            }
        }
        return $result;
    }

    public static function defaultLanguageId(array $languages, string $code): int {
        $first = 0;
        foreach ($languages as $language) {
            $id = (int)($language['language_id'] ?? 0);
            if ($id <= 0) { continue; }
            if ($first === 0) { $first = $id; }
            if (($language['code'] ?? '') === $code) { return $id; }
        }
        return $first;
    }

    /** The default tab exposes legacy values without duplicating them in the form. */
    public static function formRows($input, $existing, array $languages, string $code, array $legacy): array {
        $rows = self::sanitize($input, $existing, array_column($languages, 'language_id'));
        $id = self::defaultLanguageId($languages, $code);
        if ($id > 0 && !is_array($input)) {
            foreach (self::LIMITS as $field => $limit) {
                if (($rows[$id][$field] ?? '') === '') {
                    $rows[$id][$field] = (string)($legacy['config_' . $field] ?? '');
                }
            }
        }
        return $rows;
    }

    /** Keep scalar OpenCart settings synchronized with the selected default language. */
    public static function prepareTabPost(array $post, array $languages, string $previousCode, $existing): array {
        if (($post['home_meta_tabs'] ?? null) !== '1' || !$languages) { return $post; }
        $code = is_string($post['config_language'] ?? null) ? $post['config_language'] : $previousCode;
        $id = self::defaultLanguageId($languages, $code);
        if ($id <= 0) { return $post; }
        $input = is_array($post['config_home_meta_localized'] ?? null) ? $post['config_home_meta_localized'] : array();
        $rows = self::sanitize($input, $existing, array_column($languages, 'language_id'));
        $default = self::sanitizeRow(is_array($input[$id] ?? null) ? $input[$id] : array());
        $rows[$id] = $default;
        foreach ($default as $field => $value) {
            $post['config_' . $field] = $value;
        }
        $post['config_home_meta_localized'] = $rows;
        return $post;
    }

    private static function sanitizeRow(array $row): array {
        $result = array();
        foreach (self::LIMITS as $field => $limit) {
            $value = is_string($row[$field] ?? null) ? trim($row[$field]) : '';
            $value = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $value) ?? '';
            if (function_exists('utf8_substr')) { $value = utf8_substr($value, 0, $limit); }
            elseif (function_exists('mb_substr')) { $value = mb_substr($value, 0, $limit, 'UTF-8'); }
            else { preg_match('/^.{0,' . $limit . '}/us', $value, $m); $value = $m[0] ?? ''; }
            $result[$field] = $value;
        }
        return $result;
    }

    /** Trust configured language directories, never infer from a cookie or request URI. */
    public static function folderUrls($config, array $languages, bool $secure): array {
        $external = (bool)$config->get('langdir_status');
        if (!$external && !$config->get('codecart_language_prefix_enabled')) { return array(); }
        $base = trim((string)$config->get($secure ? 'config_ssl' : 'config_url'));
        if ($base === '' && $secure) { $base = trim((string)$config->get('config_url')); }
        $parts = parse_url($base);
        if (!is_array($parts) || empty($parts['host']) || !in_array(strtolower((string)($parts['scheme'] ?? '')), array('http','https'), true) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) { return array(); }
        $base = rtrim($base, '/') . '/';
        $dirs = $config->get('langdir_dir');
        $default = (string)$config->get('config_language');
        $out = array(); $owners = array(); $duplicates = array();
        foreach ($languages as $code => $language) {
            if (empty($language['status'])) { continue; }
            $id = (int)($language['language_id'] ?? 0);
            if ($id <= 0) { continue; }
            $code = (string)($language['code'] ?? $code);
            if ($external) {
                if ($config->get('langdir_off') && $code === $default) { $raw = ''; }
                elseif (is_array($dirs) && array_key_exists($id, $dirs) && is_string($dirs[$id])) { $raw = $dirs[$id]; }
                else { continue; }
            } else {
                if (!array_key_exists('url_prefix', $language) || !is_string($language['url_prefix'])) { continue; }
                $raw = $language['url_prefix'];
            }
            $prefix = strtolower(trim($raw, " /\t\n\r\0\x0B"));
            if ($prefix !== '' && !preg_match('/^[a-z0-9][a-z0-9-]{0,31}$/D', $prefix)) { continue; }
            $url = $base . ($prefix !== '' ? rawurlencode($prefix) . '/' : '');
            if (isset($owners[$url]) && $owners[$url] !== $id) {
                $duplicates[$id] = true; $duplicates[$owners[$url]] = true;
            }
            $owners[$url] = $id; $out[$id] = $url;
        }
        return array_diff_key($out, $duplicates);
    }
}
