<?php
$root=sys_get_temp_dir().'/cc-integrity-'.bin2hex(random_bytes(6));
mkdir($root.'/system/config',0777,true);mkdir($root.'/admin',0777,true);
define('DIR_SYSTEM',$root.'/system/');
register_shutdown_function(static function () use ($root): void {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
        $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($root);
});
require $argv[1] ?? dirname(__DIR__).'/upload/system/library/codecart/src/FileIntegrity.php';
file_put_contents($root.'/.htaccess','custom rules');file_put_contents($root.'/index.php','changed');file_put_contents($root.'/admin/.htaccess','changed nested');
file_put_contents(DIR_SYSTEM.'config/codecart_integrity.json',json_encode(['files'=>array_fill_keys(['.htaccess','index.php','admin/.htaccess','missing.php'],hash('sha256','original'))]));
$f=new CodeCart\Core\FileIntegrity(null);$a=$f->check();
if($a['checked']!==3||$a['changed']!==2||$a['missing']!==1||array_column($a['items'],'file')!==['index.php','admin/.htaccess','missing.php']){throw new RuntimeException(json_encode($a));}
unlink($root.'/.htaccess');$b=$f->check();if($a!==$b)throw new RuntimeException('root htaccess absence affected report');
echo "Integrity regression passed\n";
