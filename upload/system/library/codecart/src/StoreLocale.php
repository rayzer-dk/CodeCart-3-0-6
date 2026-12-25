<?php
namespace CodeCart\Core;

/** Language-specific display identity of one store; legacy scalar values are the default. */
final class StoreLocale {
    private const LIMITS = array('name' => 64, 'owner' => 64, 'address' => 256, 'open' => 2000, 'comment' => 4000, 'logo' => 1024);

    public static function logoPath($value, string $imageRoot): string {
        if (!is_string($value)) { return ''; }
        $value = trim(html_entity_decode($value, ENT_QUOTES, 'UTF-8'));
        if ($value === '' || strlen($value) > self::LIMITS['logo'] || strpos($value, '..') !== false
            || !preg_match('~^[\pL\pN_ .()@+/-]+\.(?:jpe?g|png|gif|webp|avif|svg)$~iuD', $value)
            || $value[0] === '/') { return ''; }
        $root = realpath($imageRoot);
        $path = realpath(rtrim($imageRoot, '/\\') . DIRECTORY_SEPARATOR . $value);
        if ($root === false || $path === false || !is_file($path)
            || strpos(str_replace('\\', '/', $path), rtrim(str_replace('\\', '/', $root), '/') . '/') !== 0) { return ''; }
        return $value;
    }

    private static function cleanValue(string $field, $value, string $root): string {
        if ($field === 'logo') { return self::logoPath($value, $root); }
        if (!is_string($value)) { return ''; }
        $value = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '');
        if (function_exists('utf8_substr')) { return utf8_substr($value, 0, self::LIMITS[$field]); }
        if (function_exists('mb_substr')) { return mb_substr($value, 0, self::LIMITS[$field], 'UTF-8'); }
        preg_match('/^.{0,' . self::LIMITS[$field] . '}/us', $value, $m);
        return $m[0] ?? '';
    }

    private static function cleanRows($existing, string $root): array {
        $rows = array();
        foreach (is_array($existing) ? $existing : array() as $id => $row) {
            if (filter_var($id, FILTER_VALIDATE_INT, array('options' => array('min_range' => 1))) === false || !is_array($row)) { continue; }
            foreach (self::LIMITS as $field => $limit) {
                if (array_key_exists($field, $row)) { $rows[(int)$id][$field] = self::cleanValue($field, $row[$field], $root); }
            }
        }
        return $rows;
    }

    private static function legacyRow(array $legacy, string $root): array {
        $row = array();
        foreach (self::LIMITS as $field => $limit) {
            $row[$field] = self::cleanValue($field, $legacy['config_' . $field] ?? '', $root);
        }
        return $row;
    }

    public static function formRows($existing, array $languages, string $code, array $legacy, string $root): array {
        $rows = self::cleanRows($existing, $root);
        $defaultId = HomeSeo::defaultLanguageId($languages, $code);
        if ($defaultId > 0) { $rows[$defaultId] = self::legacyRow($legacy, $root); }
        return $rows;
    }

    public static function preparePost(array $post, array $languages, string $previousCode, array $legacy, $existing, string $root): array {
        $rows = self::cleanRows($existing, $root);
        $oldId = HomeSeo::defaultLanguageId($languages, $previousCode);
        $code = is_string($post['config_language'] ?? null) ? $post['config_language'] : $previousCode;
        $newId = HomeSeo::defaultLanguageId($languages, $code);
        if ($oldId === 0 || $newId === 0 || ($post['store_locale_tabs'] ?? null) !== '1') {
            unset($post['config_store_localized']);
            if ($rows) {
                if ($oldId > 0 && $newId > 0) {
                    $rows[$oldId] = self::legacyRow($legacy, $root);
                    $rows[$newId] = self::legacyRow(array_replace($legacy, $post), $root);
                }
                $post['config_store_localized'] = $rows;
            }
            return $post;
        }

        // Every rendered form has the legacy values in the old default-language tab.
        // Preserve them even if a partial request omits a field or another language.
        $rows[$oldId] = self::legacyRow($legacy, $root);
        $input = is_array($post['config_store_localized'] ?? null) ? $post['config_store_localized'] : array();
        foreach ($languages as $language) {
            $id = (int)($language['language_id'] ?? 0);
            if ($id <= 0 || !isset($input[$id]) || !is_array($input[$id])) { continue; }
            foreach (self::LIMITS as $field => $limit) {
                if (array_key_exists($field, $input[$id])) {
                    $rows[$id][$field] = self::cleanValue($field, $input[$id][$field], $root);
                }
            }
        }
        $default = array();
        foreach (self::LIMITS as $field => $limit) {
            $value = $rows[$newId][$field] ?? '';
            // An untranslated field inherits the previous default when default language changes.
            if ($newId !== $oldId && $value === '') { $value = $rows[$oldId][$field] ?? ''; }
            $default[$field] = $value;
            $post['config_' . $field] = $value;
        }
        $rows[$newId] = $default;
        $post['config_store_localized'] = $rows;
        return $post;
    }

    /** Existing controllers and extensions continue to read scalar config keys. */
    public static function apply($config, int $languageId, string $root): void {
        $rows = $config->get('config_store_localized');
        $row = is_array($rows) && isset($rows[$languageId]) && is_array($rows[$languageId]) ? $rows[$languageId] : array();
        foreach (self::LIMITS as $field => $limit) {
            if (!isset($row[$field]) || !is_string($row[$field])) { continue; }
            $value = self::cleanValue($field, $row[$field], $root);
            if ($value !== '') { $config->set('config_' . $field, $value); }
        }
    }
}
