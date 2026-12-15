<?php
// Execute real filename and filesystem routines without bootstrapping a shop.
class Controller { public $load, $language, $user, $request, $response, $log; }
if (!function_exists('utf8_strtolower')) { function utf8_strtolower($s) { return mb_strtolower($s, 'UTF-8'); } }
require dirname(__DIR__) . '/upload/admin/controller/common/filemanager.php';
$c = new ControllerCommonFileManager();
function fmCall($c, $name, ...$args) { return (new ReflectionMethod($c, $name))->invoke($c, ...$args); }
function fmCheck($value, $message) { if (!$value) { throw new RuntimeException($message); } }
$root = sys_get_temp_dir() . '/cc-fm-' . bin2hex(random_bytes(6));
mkdir($root);
try {
    fmCheck(fmCall($c, 'normalizeImageFilename', 'Foto_А.JPG', 'JPG') === 'foto-a.jpg', 'Mixed alphabet');
    fmCheck(fmCall($c, 'normalizeImageStem', 'Насоси, 2.0', 'folder', 128) === 'nasosy-2-0', 'Folder normalization');
    fmCheck(fmCall($c, 'normalizeImageStem', 'CON', 'folder', 128) === 'folder-con', 'Reserved name');
    $dir = $root . '/old,folder.[1]';
    mkdir($dir);
    file_put_contents($dir . '/PHOTO.JPG', 'old');
    file_put_contents($dir . '/other.PNG', 'old');
    file_put_contents($dir . '/.temporary.jpg', 'hidden');
    file_put_contents($dir . '/text.txt', 'hidden');
    [$folders, $files] = fmCall($c, 'listImageEntries', $root, 'folder.[1]');
    fmCheck($folders === [$dir], 'Literal folder search with punctuation');
    [$folders, $files] = fmCall($c, 'listImageEntries', $dir, 'hOt');
    fmCheck($files === [$dir . '/PHOTO.JPG'], 'Case-insensitive substring search');
    [$folders, $files] = fmCall($c, 'listImageEntries', $dir, '');
    fmCheck(count($files) === 2, 'Only visible images');
    [$folders, $files, $limited] = fmCall($c, 'listImageEntries', $root, 'photo', true);
    fmCheck($files === [$dir . '/PHOTO.JPG'] && !$limited, 'Recursive image search');
    [$folders, $files, $limited] = fmCall($c, 'listImageEntries', $root, 'photo', true, 1);
    fmCheck($limited, 'Recursive search budget is visible');
    fmCheck(fmCall($c, 'resolveCatalogEntry', 'catalog/old,folder.[1]/PHOTO.JPG', $root) === $dir . '/PHOTO.JPG', 'Literal canonical source path');
    fmCheck(fmCall($c, 'resolveCatalogEntry', 'catalog/old,folder.[1]/../old,folder.[1]/PHOTO.JPG', $root) === null, 'Traversal aliases rejected');
    fmCheck(fmCall($c, 'resolveCatalogEntry', 'catalog', $root, true) === $root, 'Root destination allowed');
    if (function_exists('symlink') && @symlink($dir, $root . '/alias')) {
        fmCheck(fmCall($c, 'resolveCatalogEntry', 'catalog/alias/PHOTO.JPG', $root) === null, 'Symlink ancestor rejected');
        unlink($root . '/alias');
    }
    // Exercise the current bounded hash endpoint, not the retired folder-only helper.
    if (!defined('DIR_IMAGE')) { define('DIR_IMAGE', $root . '/'); }
    mkdir($root . '/catalog');
    mkdir($root . '/catalog/second');
    file_put_contents($root . '/catalog/PHOTO.JPG', 'old');
    file_put_contents($root . '/catalog/second/other.PNG', 'old');
    $c->load = new class { function language($route) {} };
    $c->language = new class { function get($key) { return $key; } };
    $c->user = new class { function hasPermission($kind, $route) { return true; } };
    $c->request = (object)['server'=>['REQUEST_METHOD'=>'POST'],'post'=>[]];
    $c->response = new class { public array $json = []; function addHeader($v) {} function setOutput($v) { $this->json = json_decode($v,true,512,JSON_THROW_ON_ERROR); } };
    $c->log = new class { function write($message) {} };
    $scan = function(array $paths) use ($c) {
        $c->request->post = ['directory'=>'','path'=>$paths];
        $c->duplicateHashes();
        return $c->response->json;
    };
    $paths = ['catalog/PHOTO.JPG','catalog/second/other.PNG'];
    $dupes = $scan($paths);
    fmCheck(count($dupes['hashes']) === 2 && $dupes['hashes'][0]['hash'] === $dupes['hashes'][1]['hash'], 'Identical contents detected across names and folders');
    file_put_contents($root . '/catalog/second/other.PNG', 'new');
    $dupes = $scan($paths);
    fmCheck($dupes['hashes'][0]['hash'] !== $dupes['hashes'][1]['hash'], 'Same size but different bytes not duplicates');
    fmCheck(isset($scan(array_fill(0,51,$paths[0]))['error']), 'Duplicate scan entry budget enforced');
    $large = fopen($root . '/catalog/large.jpg','wb');
    ftruncate($large,134217729);
    fclose($large);
    $dupes = $scan(['catalog/large.jpg']);
    fmCheck($dupes['partial'] && $dupes['skipped'] === 1 && !$dupes['hashes'], 'Duplicate scan byte budget reported');
    unlink($root . '/catalog/large.jpg');
    unlink($root . '/catalog/PHOTO.JPG');
    unlink($root . '/catalog/second/other.PNG');
    rmdir($root . '/catalog/second');
    rmdir($root . '/catalog');
    $png = $dir . '/metadata.png';
    file_put_contents($png, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a0ioAAAAASUVORK5CYII='));
    $meta = fmCall($c, 'imageMetadata', $png);
    fmCheck($meta['width'] === 1 && $meta['height'] === 1 && $meta['format'] === 'PNG', 'Image header dimensions and format');
    fmCheck($meta['size_bytes'] === filesize($png) && $meta['modified'] === filemtime($png), 'Image size and modification date');
    unlink($png);
    mkdir($dir . '/child,1.0');
    mkdir($dir . '/.hidden');
    $children = fmCall($c, 'folderChildren', $dir);
    fmCheck($children['folders'] === ['child,1.0'] && !$children['partial'], 'Literal visible folder tree');
    rmdir($dir . '/child,1.0');
    rmdir($dir . '/.hidden');
    $trash = $root . '/.trash';
    mkdir($trash, 0700);
    $id = fmCall($c, 'trashPut', $trash, $root, 'catalog/old,folder.[1]/other.PNG');
    fmCheck(!file_exists($dir . '/other.PNG'), 'Trash removes original path');
    $record = fmCall($c, 'trashRecord', $trash, $id);
    fmCheck($record['path'] === 'catalog/old,folder.[1]/other.PNG' && $record['size'] === 3, 'Trash journal keeps original path and size');
    file_put_contents($dir . '/other.png', 'replacement');
    $conflict = false;
    try { fmCall($c, 'trashRestore', $trash, $root, $id); } catch (RuntimeException $e) { $conflict = true; }
    fmCheck($conflict && is_file($trash . '/' . $id . '/image.bin') && file_get_contents($dir . '/other.png') === 'replacement', 'Restore refuses case-insensitive conflict');
    unlink($dir . '/other.png');
    fmCheck(fmCall($c, 'trashRestore', $trash, $root, $id), 'Restore succeeds');
    fmCheck(file_get_contents($dir . '/other.PNG') === 'old' && fmCall($c, 'trashRecord', $trash, $id) === null, 'Original bytes restored and journal removed');
    fmCheck(fmCall($c, 'trashRecord', $trash, '../old,folder.[1]') === null, 'Trash traversal rejected');
    rmdir($trash);
    $opts = fmCall($c, 'imageManagerOptions', ['max_width'=>1,'quality'=>999,'position'=>'invalid']);
    fmCheck($opts['auto_resize'] === 0 && $opts['auto_watermark'] === 0 && $opts['max_width'] === 1920 && $opts['quality'] === 85 && $opts['position'] === 'rb', 'Safe defaults and bounds');
    if (function_exists('imagecreatetruecolor')) {
        $src = $dir . '/edit-test.png';
        $im = imagecreatetruecolor(100, 80);
        imagepng($im, $src);
        fmCheck(fmCall($c, 'isStaticPng', $src), 'Static PNG detected');
        $hash = hash_file('sha256', $src);
        $opts = fmCall($c, 'imageManagerOptions', ['max_width'=>64,'max_height'=>64]);
        $target = fmCall($c, 'createEditedImage', $src, $root, $opts, ['rotate'=>90,'crop_x'=>10,'crop_y'=>10,'crop_width'=>80,'crop_height'=>60]);
        $size = getimagesize($target);
        fmCheck($size[0] === 48 && $size[1] === 64 && hash_file('sha256', $src) === $hash, 'Crop rotate resize preserves source');
        unlink($target); unlink($src);
    }
    fmCheck(fmCall($c, 'isImageCacheVariant', 'photo-100x100-vabc-123-cover-q85.webp', 'photo'), 'Recognizes generated cache');
    fmCheck(fmCall($c, 'isImageCacheVariant', 'photo-svg-1234567890abcdef.svg', 'photo'), 'Recognizes sanitized SVG cache');
    fmCheck(!fmCall($c, 'isImageCacheVariant', 'photo-other-100x100-vabc-123.jpg', 'photo'), 'Does not match other image stem');
    fmCheck(!fmCall($c, 'isImageCacheVariant', 'photo.jpg', 'photo'), 'Does not match original');
    $staged = $dir . '/.staged';
    $part = $dir . '/.part';
    file_put_contents($staged, ''); file_put_contents($part, 'abc');
    fmCall($c, 'appendChunkData', $staged, $part, 0, 3);
    fmCheck(file_get_contents($staged) === 'abc', 'First chunk stored');
    $rejected = false;
    try { fmCall($c, 'appendChunkData', $staged, $part, 0, 3); } catch (RuntimeException $e) { $rejected = true; }
    fmCheck($rejected && file_get_contents($staged) === 'abc', 'Repeated chunk cannot corrupt data');
    file_put_contents($part, 'def');
    fmCall($c, 'appendChunkData', $staged, $part, 3, 3);
    fmCheck(file_get_contents($staged) === 'abcdef', 'Sequential chunks assembled');
    unlink($staged); unlink($part);
    if (!defined('DIR_IMAGE')) { define('DIR_IMAGE', $root . '/'); }
    $needles = fmCall($c, 'contentReferenceNeedles', 'catalog/legacy/My photo.JPG');
    fmCheck(in_array('my photo.jpg', $needles, true) && in_array('my%20photo.jpg', $needles, true), 'Content audit catches literal and URL-encoded filenames');
    $needles = fmCall($c, 'contentReferenceNeedles', 'catalog/legacy/logo.png');
    fmCheck(in_array('logo.png', $needles, true) && in_array('logo-', $needles, true), 'Content audit includes generated variant stems');
    mkdir($root . '/folder-check');
    file_put_contents($root . '/folder-check/picture.png', 'image');
    fmCheck(fmCall($c, 'expandContentReferencePaths', ['folder-check']) === ['folder-check','folder-check/picture.png'], 'Folder audit includes descendants with bare references');
    unlink($root . '/folder-check/picture.png');
    rmdir($root . '/folder-check');
    $needles = fmCall($c, 'contentReferenceNeedles', 'catalog/legacy/My photo.JPG');
    fmCheck(in_array('my+photo.jpg', $needles, true) && in_array('my%20photo-', $needles, true), 'Form-encoded name and encoded cached stem protected');
    $needles = fmCall($c, 'contentReferenceNeedles', 'catalog/legacy/логотип.png');
    fmCheck(in_array('\\u043b\\u043e\\u0433\\u043e\\u0442\\u0438\\u043f.png', $needles, true), 'JSON Unicode filename protected');
    $reserved = fmCall($c, 'existingImageNames', $dir);
    fmCheck(fmCall($c, 'uniqueImageFilename', $dir, 'photo.jpg', $reserved) === 'photo-2.jpg', 'Case-insensitive conflict');
    fmCheck(!fmCall($c, 'storeImageExclusive', $dir . '/PHOTO.JPG', ['sanitized_svg' => 'new']), 'Existing file rejected');
    fmCheck(file_get_contents($dir . '/PHOTO.JPG') === 'old', 'Original intact');
    fmCheck(fmCall($c, 'storeImageExclusive', $dir . '/new.svg', ['sanitized_svg' => '<svg/>']), 'Exclusive creation');
    fmCheck(!fmCall($c, 'storeImageExclusive', $dir . '/new.svg', ['sanitized_svg' => 'other']), 'Second writer rejected');
    fmCheck(file_get_contents($dir . '/new.svg') === '<svg/>', 'First writer intact');
    fmCheck(!fmCall($c, 'storeImageExclusive', $dir . '/failed.jpg', ['tmp_name' => $dir . '/PHOTO.JPG', 'size' => 999]), 'Partial copy fails');
    fmCheck(!file_exists($dir . '/failed.jpg'), 'Partial copy cleaned');
    echo "PASS image manager literal paths, normalized names and exclusive writes\n";
} finally {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $item) { $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); }
    rmdir($root);
}
