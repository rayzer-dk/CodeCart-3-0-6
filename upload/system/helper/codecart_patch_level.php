<?php
// Minimum upstream fixes for the October 2026 advisory. Hosts may backport fixes.
function codecart_php_patch_notice(int $version): bool {
    $floor = array(802 => 80235, 803 => 80336, 804 => 80427, 805 => 80512);
    $branch = intdiv($version, 100);
    return isset($floor[$branch]) && $version < $floor[$branch];
}
