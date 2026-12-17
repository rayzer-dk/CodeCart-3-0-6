<?php
require_once __DIR__ . '/../upload/system/library/codecart/src/LostUrlMonitor.php';
use CodeCart\Core\LostUrlMonitor;
$base = 'https://example.test/';
foreach (['/config/secrets.yml','/terraform.tfvars','/web.config','/backup.tar.gz','/backup.7z','/backup.rar','/db.sql.gz','/ipfs/bafkreicid','/Alvin9999/https://example.com/foo'] as $path) {
    $request = ['REQUEST_METHOD'=>'GET','REQUEST_URI'=>$path,'HTTP_USER_AGENT'=>'Mozilla/5.0'];
    if (LostUrlMonitor::candidate($request, [], $base) !== null) { throw new RuntimeException('Technical path retained: '.$path); }
}
$request = ['REQUEST_METHOD'=>'GET','REQUEST_URI'=>'/en/parts/belt-100','HTTP_USER_AGENT'=>'Mozilla/5.0','HTTP_REFERER'=>'https://example.test/en/parts/belt-100'];
$item = LostUrlMonitor::candidate($request, ['path'=>'1_2','product_id'=>3], $base, 'en');
if (!$item || $item['kind'] !== 'product' || $item['referred'] || $item['url'] !== '/en/parts/belt-100') { throw new RuntimeException('Content classification failed'); }
$request['HTTP_REFERER'] = 'https://example.test/en/parts';
if (!LostUrlMonitor::candidate($request, [], $base, 'en')['referred']) { throw new RuntimeException('Internal referral lost'); }
echo "Lost URL noise regression passed\n";
