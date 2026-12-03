<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/upload/system/library/codecart/src/AdminTableAudit.php';
use CodeCart\Core\AdminTableAudit;
function same($actual,$expected,string $message): void {
    if ($actual !== $expected) { throw new RuntimeException($message.' '.json_encode($actual)); }
}
$prefix='<table><thead><tr><td>Name</td><td>Model</td><td>Actions</td></tr></thead><tbody>';
$suffix='</tbody></table>';
$valid=$prefix.'{% for product in products %}<tr><td>{{ product.name }}</td><td>{{ product.model }}</td><td>edit</td></tr>{% else %}<tr><td colspan="3">Empty</td></tr>{% endfor %}'.$suffix;
same(AdminTableAudit::inspect($valid)['issues'],[],'Valid template');
same(AdminTableAudit::inspect($valid)['checked'],1,'Checked valid table');
$photo=str_replace('<td>{{ product.name }}</td>','<td>Photo</td><td>{{ product.name }}</td>',$valid);
same(count(AdminTableAudit::introduced($valid,$photo)),1,'Extra photo cell');
$views=str_replace('<td>Actions</td>','<td>Views</td><td>Actions</td>',$valid);
same(count(AdminTableAudit::introduced($valid,$views)),2,'Missing views cells including empty state');
same(AdminTableAudit::introduced($photo,"\n".$photo),[],'Existing mismatch not reattributed');
$conditional=$prefix.'<tr><td>Name</td>{% if show %}<td>Model</td>{% endif %}<td>Action</td></tr>'.$suffix;
same(AdminTableAudit::inspect($conditional)['deferred'],1,'Conditional columns deferred');
$nested=$prefix.'<tr><td><table><tr><td>x</td></tr></table></td><td>b</td><td>c</td></tr>'.$suffix;
same(AdminTableAudit::inspect($nested)['issues'],[],'Nested table does not add outer cells');
$spans=$prefix.'<tr><td rowspan="2">x</td><td>y</td><td>z</td></tr><tr><td>b</td><td>c</td></tr>'.$suffix;
same(AdminTableAudit::inspect($spans)['deferred'],1,'Row spans deferred');
same(AdminTableAudit::inspect('<script>var markup="<table><tr></tr></table>";</script>'.$valid)['tables'],1,'Ignore script markup');
echo "PASS table structural audit (native, photo, views, empty, dynamic, nested and rowspan).\n";
// Release gate: inspect every native admin template, not just synthetic fixtures.
$root = dirname(__DIR__).'/upload/admin/view/template';
$inventory = ['files'=>0,'tables'=>0,'checked'=>0,'deferred'=>0];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
    if (!$file->isFile() || strtolower($file->getExtension()) !== 'twig') { continue; }
    $inventory['files']++;
    $result = AdminTableAudit::inspect((string)file_get_contents($file->getPathname()));
    foreach (['tables','checked','deferred'] as $key) { $inventory[$key] += $result[$key]; }
    if ($result['issues']) {
        throw new RuntimeException('Native table mismatch in '.substr($file->getPathname(),strlen($root)+1).': '.json_encode($result['issues']));
    }
}
if ($inventory['files'] < 100 || $inventory['checked'] < 100) {
    throw new RuntimeException('Incomplete native template inventory');
}
echo 'PASS native table inventory '.json_encode($inventory, JSON_THROW_ON_ERROR).PHP_EOL;

