<?php
namespace CodeCart\Core;

/** Metadata-only installer history operations must never alter installed files or rollback ownership. */
final class InstallerHistory {
    public const SETTING_CODE = 'codecart_installer_history';
    public const SETTING_KEY = 'codecart_installer_history_archived';

    public static function filter($value): string {
        if (!is_string($value)) { return ''; }
        $value = trim(preg_replace('/[\x00-\x1F\x7F]/u', '', html_entity_decode($value, ENT_QUOTES, 'UTF-8')) ?? '');
        if (function_exists('mb_substr')) { return mb_substr($value, 0, 255, 'UTF-8'); }
        preg_match('/^.{0,255}/us', $value, $match);
        return $match[0] ?? '';
    }

    public static function ids($values): array {
        $ids = array();
        foreach (is_array($values) ? $values : array() as $value) {
            if ((is_int($value) || is_string($value)) && filter_var($value, FILTER_VALIDATE_INT, array('options' => array('min_range' => 1))) !== false) {
                $ids[] = (int)$value;
            }
        }
        return array_values(array_unique($ids));
    }

    public static function hasCurrentModification(array $info): bool {
        return !empty($info['enabled']);
    }

    public static function isSuperseded(array $info, bool $liveSuccessor): bool {
        return !self::hasCurrentModification($info) && (!empty($info['shared_newer']) || $liveSuccessor);
    }

    public static function isEmptyMetadata(array $info, ?array $summary): bool {
        return empty($info['modifications']) && empty($info['paths'])
            && ($summary === null || (empty($summary['count']) && in_array($summary['status'] ?? '', array('complete', 'uninstalled'), true)));
    }

    public static function canArchive(array $info, bool $liveSuccessor, ?array $summary, bool $oldRecord): bool {
        if (self::hasCurrentModification($info)) { return false; }
        if ($summary !== null && !in_array($summary['status'] ?? '', array('complete', 'uninstalled'), true)) { return false; }
        return self::isSuperseded($info, $liveSuccessor) || ($oldRecord && self::isEmptyMetadata($info, $summary));
    }

    public static function canRemoveRecord(array $info, ?array $summary, bool $hasSuccessor, bool $hasPrevious, bool $oldRecord, bool $pendingUpload): bool {
        return $oldRecord && !$pendingUpload && !$hasSuccessor && !$hasPrevious && self::isEmptyMetadata($info, $summary);
    }

    public static function oldRecord($date): bool {
        if (!is_string($date) || $date === '') { return false; }
        $time = strtotime($date);
        return $time !== false && $time < time() - 3600;
    }
}
