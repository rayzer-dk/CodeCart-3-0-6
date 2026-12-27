<?php
require_once __DIR__.'/../upload/system/library/codecart/src/MerchantApiProfile.php';
use CodeCart\Core\MerchantApiProfile;
function ok(bool $value,string $message): void { if (!$value) { throw new RuntimeException('FAIL '.$message); } }
function rejects(callable $fn,string $message): void {
    try { $fn(); } catch (RuntimeException $e) { return; }
    throw new RuntimeException('FAIL '.$message);
}
function removeFixture(string $p): void {
    foreach (glob($p.'/*') ?: [] as $child) { if (is_dir($child) && !is_link($child)) { removeFixture($child); } else { unlink($child); } }
    rmdir($p);
}
$dir=sys_get_temp_dir().'/merchant-profile-'.bin2hex(random_bytes(6));
mkdir($dir,0700); mkdir($dir.'/public',0700); mkdir($dir.'/storage',0700);
try {
    rejects(fn()=>MerchantApiProfile::directory($dir.'/public',$dir.'/public'),'reject public storage');
    $private=MerchantApiProfile::directory($dir.'/storage',$dir.'/public');
    $profile=new MerchantApiProfile($private,0,'uk-ua');
    $called=0; $requests=[];
    $xml=static function(string $language='uk-ua',string $condition='used',string $availability='in_stock',string $date='',string $price='100.25 UAH'): string {
        return '<?xml version="1.0"?><rss xmlns:g="http://base.google.com/ns/1.0"><channel><language>'.$language.'</language><item><g:id>5</g:id><title>Pump</title><link>https://shop.example/pump</link><description>Working pump</description><g:image_link>https://shop.example/pump.jpg</g:image_link><g:condition>'.$condition.'</g:condition><g:availability>'.$availability.'</g:availability><g:price>'.$price.'</g:price>'.$date.'</item></channel></rss>';
    };
    $current=$xml();
    $download=static function($url,$handle) use (&$called,&$current): void {
        ++$called; ok($url==='https://shop.example/index.php?route=extension/feed/google_base&lang=uk-ua','fixed native feed URL'); fwrite($handle,$current);
    };
    $transport=static function($method,$url,$headers,$body) use (&$requests): array {
        $requests[]=[$method,$url,$body];
        if (str_contains($url,'oauth2.googleapis.com')) { return ['status'=>200,'body'=>'{"access_token":"fake-token"}','retry_after'=>0]; }
        if (str_contains($url,'datasources/v1')) { return ['status'=>200,'body'=>'{"name":"accounts/1/dataSources/2","input":"API","primaryProductDataSource":{"feedLabel":"UA","contentLanguage":"uk"}}','retry_after'=>0]; }
        if ($method==='GET') { return ['status'=>404,'body'=>'{}','retry_after'=>0]; }
        $item=json_decode($body,true);
        ok(in_array($item['productAttributes']['condition'],['USED','REFURBISHED'],true),'condition sent correctly');
        ok($item['productAttributes']['price']['amountMicros']==='100250000','currency micros');
        if ($item['productAttributes']['availability']==='BACKORDER') { ok(isset($item['productAttributes']['availabilityDate']),'dispatch date mapped'); }
        return ['status'=>200,'body'=>json_encode(['offerId'=>$item['offerId'],'feedLabel'=>$item['feedLabel'],'contentLanguage'=>$item['contentLanguage']]),'retry_after'=>0];
    };
    ok($profile->tick($download,$transport)['status']==='disabled' && !is_dir($private),'OFF does not create directory');
    $input=['enabled'=>false,'store_url'=>'https://shop.example/','account_id'=>'1','data_source_id'=>'2','feed_label'=>'UA','currency'=>'UAH','batch_size'=>50];
    rejects(fn()=>$profile->save($input,'{"type":"service_account"}'),'reject malformed key');
    $rsa=openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($rsa,$pem);
    $key=json_encode(['type'=>'service_account','client_email'=>'fake@example.iam.gserviceaccount.com','private_key'=>$pem]);
    $profile->save($input,$key);
    ok($profile->keyReady() && (fileperms($private.'/'.$profile->keyName())&0777)===0600,'key private');
    ok((fileperms($private)&0777)===0700,'directory private');
    ok(!str_contains((string)file_get_contents($profile->configPath()),'PRIVATE KEY'),'secret not in config');
    rejects(fn()=>$profile->save(array_replace($input,['enabled'=>true,'confirmed'=>true])),'must preview before enabling');
    ok($profile->tick($download,$transport)['status']==='disabled' && $called===0 && !$requests,'disabled no network');
    ok($profile->preview($download)['products']===1 && !$requests,'preview fetches only storefront');
    $old=file_get_contents($private.'/'.$profile->snapshotName());
    $current=$xml('ru-ru');
    rejects(fn()=>$profile->preview($download),'wrong language refused');
    ok(file_get_contents($private.'/'.$profile->snapshotName())===$old,'last valid snapshot retained');
    $current=$xml('uk-ua','used','in_stock','','100.25 EUR');
    rejects(fn()=>$profile->preview($download),'wrong currency refused');
    rejects(fn()=>$profile->save(array_replace($input,['enabled'=>true])),'explicit confirmation required');
    ok($profile->checkConnection($transport)['status']==='source_verified','connection verification');
    ok(count(array_filter($requests,fn($r)=>str_contains($r[1],'productInputs:insert')))===0,'connection never writes');
    $profile->save(array_replace($input,['enabled'=>true,'confirmed'=>true]));
    $result=$profile->tick($download,$transport);
    ok($result['sent']===1 && $result['status']==='complete','first sync and progress');
    $count=count($requests);
    ok($profile->tick($download,$transport)['sent']===0 && count($requests)===$count,'no unnecessary retransmission');
    $current=$xml('uk-ua','refurbished','backorder');
    touch($private.'/'.$profile->snapshotName(),time()-901);
    ok($profile->preview($download)['missing_availability_date']===1,'missing date visible');
    $result=$profile->tick($download,$transport);
    ok($result['rejected_total']===1 && count($requests)===$count,'missing date rejected locally without remote write');
    $current=$xml('uk-ua','refurbished','backorder','<g:availability_date>2027-01-15T10:00:00Z</g:availability_date>');
    touch($private.'/'.$profile->snapshotName(),time()-901);
    $result=$profile->tick($download,$transport,true);
    ok($result['sent']===1,'corrected dispatch date sent');
    rejects(fn()=>$profile->save(array_replace($input,['enabled'=>true,'account_id'=>'9'])),'enabled target cannot be changed');
    $profile->save(array_replace($input,['enabled'=>false,'currency'=>'EUR']));
    ok(!$profile->read()['enabled'],'can always disable changed feed currency');
    $before=$called;
    ok($profile->tick($download,$transport)['status']==='disabled' && $called===$before,'OFF after sync');
    $other=new MerchantApiProfile($private,1,'ru-ru');
    ok($other->read()===null,'store/language isolation');
    ok($profile->keyReady(),'ordinary saves retain key');
    // A scheduled run drains multiple bounded batches; inventory is separate from the daily full catalogue.
    $schedule=new MerchantApiProfile($private,2,'uk-ua');
    $schedule->save(array_replace($input,['batch_size'=>50,'data_source_id'=>'3','feed_label'=>'UA2']),$key);
    $full=$xml();
    $itemTemplate=substr($full,strpos($full,'<item>'),strpos($full,'</item>')-strpos($full,'<item>')+7);
    $extra='';
    for ($id=6;$id<=129;$id++) $extra.=str_replace(['<g:id>5</g:id>','<title>Pump</title>'],['<g:id>'.$id.'</g:id>','<title>Pump '.$id.'</title>'],$itemTemplate);
    $full=str_replace('</channel>',$extra.'</channel>',$full);
    $inventory='<?xml version="1.0"?><rss xmlns:g="http://base.google.com/ns/1.0"><channel><language>uk-ua</language><inventory>1</inventory><item><g:id>5</g:id><g:availability>out_of_stock</g:availability><g:price>93 UAH</g:price></item></channel></rss>';
    $extra='';
    for ($id=6;$id<=130;$id++) $extra.='<item><g:id>'.$id.'</g:id><g:availability>in_stock</g:availability><g:price>100.25 UAH</g:price></item>';
    $inventory=str_replace('</channel>',$extra.'</channel>',$inventory);
    $calls=[]; $published=[];
    $downloadSchedule=static function($url,$handle) use (&$calls,&$full,&$inventory): void {
        $isInventory=str_ends_with($url,'&inventory=1'); $calls[]=$isInventory?'inventory':'catalog';
        fwrite($handle,$isInventory?$inventory:$full);
    };
    $transportSchedule=static function($method,$url,$headers,$body) use (&$published): array {
        if (str_contains($url,'oauth2.googleapis.com')) { $payload=['access_token'=>'mock']; }
        elseif (str_contains($url,'datasources/v1')) { $payload=['name'=>'accounts/1/dataSources/3','input'=>'API','primaryProductDataSource'=>['feedLabel'=>'UA2','contentLanguage'=>'uk']]; }
        elseif ($method==='GET') { return ['status'=>404,'body'=>'{}','retry_after'=>0]; }
        else { $item=json_decode($body,true); $published[]=$item; $payload=['offerId'=>$item['offerId'],'feedLabel'=>'UA2','contentLanguage'=>'uk']; }
        return ['status'=>200,'body'=>json_encode($payload),'retry_after'=>0];
    };
    $schedule->preview($downloadSchedule);
    $schedule->save(array_replace($input,['batch_size'=>50,'data_source_id'=>'3','feed_label'=>'UA2','enabled'=>true,'confirmed'=>true]));
    $result=$schedule->tick($downloadSchedule,$transportSchedule,false,true);
    ok($result['status']==='complete' && $result['sent']===125 && count($published)===125,'125 offers drain through three batches in one scheduled run');
    $schedule->tick($downloadSchedule,$transportSchedule,false,true);
    ok($calls===['catalog'] && count($published)===125,'idle runs make no new feed requests');
    touch($private.'/'.$schedule->snapshotName(),time()-43201);
    $result=$schedule->tick($downloadSchedule,$transportSchedule,false,true);
    ok($calls===['catalog','inventory'] && $result['sent']===1 && count($published)===126,'12h refresh only inventory, updates only changed existing ID');
    ok($published[125]['offerId']==='5' && $published[125]['productAttributes']['title']==='Pump' && $published[125]['productAttributes']['availability']==='OUT_OF_STOCK' && $published[125]['productAttributes']['price']['amountMicros']==='93000000','inventory merge retains catalogue attributes');
    $savedSnapshot=file_get_contents($private.'/'.$schedule->snapshotName());
    $inventory=str_replace('93 UAH','93 EUR',$inventory);
    touch($private.'/'.$schedule->snapshotName(),time()-43201);
    rejects(fn()=>$schedule->tick($downloadSchedule,$transportSchedule,false,true),'wrong inventory currency refused');
    ok(file_get_contents($private.'/'.$schedule->snapshotName())===$savedSnapshot && count($published)===126,'bad inventory leaves last valid snapshot and sends nothing');
    $catalogMarker=$private.'/s2-uk-ua-catalog.json';
    file_put_contents($catalogMarker,json_encode(['time'=>time()-86401])); chmod($catalogMarker,0600);
    $full=str_replace('Pump</title>','New title</title>',$full);
    $result=$schedule->tick($downloadSchedule,$transportSchedule,false,true);
    ok(end($calls)==='catalog' && $result['sent']===1 && end($published)['productAttributes']['title']==='New title','24h full catalogue uses fresh metadata');
    $migrationDir=$dir.'/migration';
    mkdir($migrationDir,0700);
    file_put_contents($migrationDir.'/key.json',$key); chmod($migrationDir.'/key.json',0600);
    file_put_contents($migrationDir.'/feed.xml',$xml()); chmod($migrationDir.'/feed.xml',0600);
    $migrationConfig=['enabled'=>true,'store_id'=>0,'store_url'=>'https://shop.example/','account_id'=>'1','data_source_id'=>'2',
        'content_language'=>'uk','feed_label'=>'UA','currency'=>'UAH','snapshot'=>'feed.xml','service_account'=>'key.json','batch_size'=>50];
    $migrationWrites=0; $oldType='FILE'; $oldOwner='9';
    $remote=static function($method,$url,$headers,$body) use (&$migrationWrites,&$oldType,&$oldOwner): array {
        if (str_contains($url,'oauth2.googleapis.com')) { $payload=['access_token'=>'mock']; }
        elseif (str_contains($url,'datasources/v1')) {
            $id=str_ends_with($url,'/9')?'9':'2';
            $payload=['name'=>'accounts/1/dataSources/'.$id,'input'=>$id==='9'?$oldType:'API',
                'primaryProductDataSource'=>['feedLabel'=>'UA','contentLanguage'=>'uk']];
        } elseif ($method==='GET') {
            $payload=['dataSource'=>'accounts/1/dataSources/'.$oldOwner,'offerId'=>'5','contentLanguage'=>'uk','feedLabel'=>'UA'];
        } else {
            ++$migrationWrites;
            $payload=['offerId'=>'5','contentLanguage'=>'uk','feedLabel'=>'UA'];
        }
        return ['status'=>200,'body'=>json_encode($payload),'retry_after'=>0];
    };
    $makeSync=static fn(array $config)=>new \CodeCart\Core\MerchantApiSync($config,$migrationDir,$remote);
    $now=time();
    ok($makeSync($migrationConfig)->run($now)['rejected_total']===1 && !$migrationWrites,'default blocks source takeover');
    rejects(fn()=>$makeSync($migrationConfig+['migration_source_id'=>'9']),'migration requires explicit confirmation');
    $approved=$migrationConfig+['migration_source_id'=>'9','migration_confirmed'=>true];
    touch($migrationDir.'/feed.xml',$now+1);
    $oldType='API';
    rejects(fn()=>$makeSync($approved)->run($now+2),'cannot take over another API source');
    ok(!$migrationWrites,'wrong old source does not write');
    $oldType='FILE';
    ok($makeSync($approved)->run($now+3)['sent']===1 && $migrationWrites===1,'confirmed exact FILE source transfers same product identity');
    $oldOwner='8';
    file_put_contents($migrationDir.'/feed.xml',$xml('uk-ua','refurbished')); touch($migrationDir.'/feed.xml',$now+4);
    ok($makeSync($approved)->run($now+4)['rejected_total']===1 && $migrationWrites===1,'unrelated source stays blocked during migration');
    echo "PASS: managed profiles, private files, enable/disable, source verification, snapshot identity, used/refurbished, dates, retryable atomic refresh, progress, dedup and explicit FILE-source migration.\n";
} finally { removeFixture($dir); }
