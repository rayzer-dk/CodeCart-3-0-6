<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/upload/system/library/codecart/src/AdminTableAudit.php';
use CodeCart\Core\AdminTableAudit;

$roots = array_slice($argv, 1);
if (!$roots) { $roots = [dirname(__DIR__).'/upload/admin/view/template']; }
$report = [];
foreach ($roots as $root) {
    if (!is_dir($root)) { fwrite(STDERR, "Invalid template directory\n"); exit(2); }
    $totals = ['files'=>0,'table_files'=>0,'tables'=>0,'checked'=>0,'deferred'=>0,'issues'=>0];
    $findings = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
        if (!$file->isFile() || strtolower($file->getExtension()) !== 'twig') { continue; }
        $totals['files']++;
        $result = AdminTableAudit::inspect((string)file_get_contents($file->getPathname()));
        if (!$result['tables']) { continue; }
        $totals['table_files']++;
        foreach (['tables','checked','deferred'] as $key) { $totals[$key] += $result[$key]; }
        $totals['issues'] += count($result['issues']);
        if ($result['issues'] || $result['deferred']) {
            $findings[] = ['file'=>substr($file->getPathname(),strlen(rtrim($root,'/\\'))+1), 'result'=>$result];
        }
    }
    usort($findings, static fn($a,$b)=>strcmp($a['file'],$b['file']));
    $report[] = ['root'=>basename($root),'totals'=>$totals,'findings'=>$findings];
}
echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
