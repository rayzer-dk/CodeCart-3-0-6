<?php
require dirname(__DIR__) . '/upload/system/library/codecart/src/WebpBatch.php';
use CodeCart\Core\WebpBatch;
$dir = sys_get_temp_dir() . '/cc-webp-' . bin2hex(random_bytes(6));
mkdir($dir); mkdir($dir . '/images'); mkdir($dir . '/cache');
$check = static function ($ok, $why) { if (!$ok) throw new RuntimeException($why); };
try {
    for ($i=0; $i<53; $i++) file_put_contents($dir . '/images/' . $i . '.jpg', 'fixture');
    $seen = array();
    $convert = static function ($path) use (&$seen) { $seen[] = $path; return true; };
    $job = new WebpBatch($dir . '/cache', 'test-owner');
    $first = $job->step($dir . '/images', $convert);
    $check($first['total'] === 53 && $first['next_offset'] === 25 && !$first['done'], 'first batch');
    file_put_contents($dir . '/images/new.png', 'added later');
    $second = (new WebpBatch($dir . '/cache', 'test-owner'))->step($dir . '/images', $convert);
    $check($second['total'] === 53 && $second['next_offset'] === 50, 'resume immutable manifest');
    $third = $job->step($dir . '/images', $convert);
    $check($third['done'] && $third['converted'] === 53 && count(array_unique($seen)) === 53, 'all original candidates exactly once');
    $new = $job->step($dir . '/images', $convert);
    $check($new['total'] === 54, 'new job sees new images');
    $check($job->step($dir . '/images', $convert, true)['cancelled'], 'cancel');
    $check($job->step($dir . '/images', $convert)['next_offset'] === 25, 'restart after cancel');
    echo "PASS: WebP snapshot, cursor, progress, cancellation and new files\n";
} finally {
    foreach (glob($dir . '/images/*') as $file) unlink($file);
    foreach (glob($dir . '/cache/*') as $file) unlink($file);
    rmdir($dir . '/images'); rmdir($dir . '/cache'); rmdir($dir);
}
