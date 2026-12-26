<?php
require_once __DIR__ . '/../upload/system/library/codecart/src/MerchantApiSync.php';
use CodeCart\Core\MerchantApiSync;

function check($ok, $message) {
    if (!$ok) { fwrite(STDERR,"FAIL $message\n"); exit(1); }
}
function rejected(callable $fn, string $message) {
    try { $fn(); } catch (RuntimeException $e) { return; }
    check(false, $message);
}
function removeTree(string $directory): void {
    foreach (glob($directory . '/*') ?: [] as $p) {
        if (is_dir($p)) { removeTree($p); } else { unlink($p); }
    }
    rmdir($directory);
}
$dir = sys_get_temp_dir() . '/merchant-api-fixture-' . bin2hex(random_bytes(6));
mkdir($dir, 0700);
try {
    $now = time();
    $fixtureKey = getenv('MERCHANT_TEST_KEY');
    if (is_string($fixtureKey) && $fixtureKey !== '') {
        $pem = (string)file_get_contents($fixtureKey);
    } else {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        check($key !== false, 'RSA fixture');
        check(openssl_pkey_export($key, $pem), 'RSA fixture export');
    }
    file_put_contents($dir . '/key.json', json_encode(['type'=>'service_account','client_email'=>'fixture@example.iam.gserviceaccount.com','private_key'=>$pem]));
    chmod($dir . '/key.json', 0600);
    $makeXml = static function (string $price = '125.95 DKK', string $host = 'shop.example', ?string $id2 = '2'): string {
        $items = '';
        foreach (array_filter(['1',$id2]) as $id) {
            $items .= '<item><g:id>'.$id.'</g:id><title>Product '.$id.'</title><link>https://'.$host.'/shop/p'.$id.'</link><description><![CDATA[Description]]></description><g:image_link>https://cdn.example/p1.jpg</g:image_link><g:availability>in_stock</g:availability><g:condition>new</g:condition><g:price>'.$price.'</g:price><g:sale_price>100.00 DKK</g:sale_price><g:gtin>4006381333931</g:gtin><g:item_group_id>group1</g:item_group_id><g:item_group_title>Group</g:item_group_title><g:variant_option><g:name>Size</g:name><g:value>'.$id.'</g:value></g:variant_option><g:size>'.$id.'</g:size></item>';
        }
        return '<?xml version="1.0"?><rss xmlns:g="http://base.google.com/ns/1.0"><channel><title>Shop</title><link>https://'.$host.'/shop/</link><description>Catalog</description>'.$items.'</channel></rss>';
    };
    file_put_contents($dir.'/feed.xml',$makeXml());
    chmod($dir.'/feed.xml',0600);
    $raw = ['enabled'=>false,'store_id'=>7,'store_url'=>'https://shop.example/shop/','account_id'=>'123','data_source_id'=>'456','content_language'=>'en','feed_label'=>'DK-S7','currency'=>'DKK','snapshot'=>'feed.xml','service_account'=>'key.json','batch_size'=>1,'max_snapshot_age_seconds'=>3600];
    $config = MerchantApiSync::validateConfig($raw);
    $withoutBatch=$raw; unset($withoutBatch['batch_size']);
    check(MerchantApiSync::validateConfig($withoutBatch)['batch_size']===50,'default batch is 50');
    foreach ([50,100,200] as $limit) {
        check(MerchantApiSync::validateConfig(array_replace($raw,['batch_size'=>$limit]))['batch_size']===$limit,'config accepts '.$limit);
    }
    rejected(fn()=>MerchantApiSync::validateConfig(array_replace($raw,['batch_size'=>201])),'reject above 200');

    $calls = [];
    $retry = false;
    $existingSource = false;
    $transport = static function ($method,$url,$headers,$body) use (&$calls,&$retry,&$existingSource): array {
        $calls[] = [$method,$url,$headers,$body];
        if ($url === 'https://oauth2.googleapis.com/token') {
            parse_str($body,$form);
            check($form['grant_type'] === 'urn:ietf:params:oauth:grant-type:jwt-bearer','OAuth grant');
            check(count(explode('.',$form['assertion'])) === 3,'signed JWT');
            return ['status'=>200,'body'=>'{"access_token":"mock-token","expires_in":3600}','retry_after'=>0];
        }
        if ($method === 'GET' && str_contains($url,'/products/')) {
            if ($existingSource) { return ['status'=>200,'body'=>'{"dataSource":"accounts/123/dataSources/999"}','retry_after'=>0]; }
            return ['status'=>404,'body'=>'{}','retry_after'=>0];
        }
        if ($method === 'GET') {
            check($url === 'https://merchantapi.googleapis.com/datasources/v1/accounts/123/dataSources/456','source endpoint');
            return ['status'=>200,'body'=>'{"name":"accounts/123/dataSources/456","input":"API","primaryProductDataSource":{"feedLabel":"DK-S7","contentLanguage":"en"}}','retry_after'=>0];
        }
        check($url === 'https://merchantapi.googleapis.com/products/v1/accounts/123/productInputs:insert?dataSource=accounts%2F123%2FdataSources%2F456','v1 endpoint');
        $item=json_decode($body,true);
        check($item['contentLanguage']==='en' && $item['feedLabel']==='DK-S7','scope tags');
        check($item['productAttributes']['price']['amountMicros']==='125950000','precise micros');
        check($item['productAttributes']['salePrice']['amountMicros']==='100000000','sale micros');
        check($item['productAttributes']['availability']==='IN_STOCK','enum stock');
        check($item['productAttributes']['gtins']===['4006381333931'],'validated GTIN');
        check($item['productAttributes']['variantOptions'][0]['name']==='Size','variant option');
        if ($retry) { $retry=false; return ['status'=>429,'body'=>'opaque','retry_after'=>600]; }
        return ['status'=>200,'body'=>json_encode(['offerId'=>$item['offerId'],'feedLabel'=>$item['feedLabel'],'contentLanguage'=>$item['contentLanguage']]),'retry_after'=>0];
    };
    $sync = new MerchantApiSync($config,$dir,$transport);
    check($sync->preview()['products']===2,'preview maps only two offers');
    check($sync->run($now)['status']==='disabled' && count($calls)===0,'OFF performs no network');
    $raw['enabled']=true;
    $sync = new MerchantApiSync(MerchantApiSync::validateConfig($raw),$dir,$transport);
    $retry=true;
    $report=$sync->run($now);
    check($report['status']==='retry' && $report['retry_at'] >= $now+600,'429 retry persists');
    $count=count($calls);
    check($sync->run($now+1)['status']==='retry_wait' && count($calls)===$count,'no calls during backoff');
    check($sync->run($now+601)['sent']===1,'first item after backoff');
    check($sync->run($now+602)['sent']===1,'second item after restart');
    $count=count($calls);
    check($sync->run($now+603)['sent']===0 && count($calls)===$count,'finished queue no repeat sends');
    // New identical feed snapshot remains unchanged at product level.
    touch($dir.'/feed.xml',$now+10);
    check($sync->run($now+604)['sent']===0 && count($calls)===$count,'identical products skipped');
    // A changed item in an existing source is not moved to this API source.
    file_put_contents($dir.'/feed.xml',$makeXml('125.96 DKK'));
    touch($dir.'/feed.xml',$now+11);
    $existingSource=true;
    $beforePosts=count(array_filter($calls,static fn($call)=>str_contains($call[1],'productInputs:insert')));
    $report=$sync->run($now+605);
    check($report['rejected_total']===1 && $report['sent']===0,'remote ownership conflict detected');
    check(count(array_filter($calls,static fn($call)=>str_contains($call[1],'productInputs:insert')))===$beforePosts,'conflict does not write');
    check($sync->run($now+606)['rejected_total']===2,'second ownership conflict');
    file_put_contents($dir.'/feed.xml',$makeXml('125.96 DKK','shop.example',null));
    touch($dir.'/feed.xml',$now+12);
    check($sync->run($now+607)['absent_from_new_snapshot']===1,'missing offer warning');
    check($sync->status()['absent_offer_ids_sample']===['2'],'missing offer ID is visible');
    // A -> B -> C: a repeatedly absent offer remains unresolved on later snapshots.
    touch($dir.'/feed.xml',$now+13);
    check($sync->run($now+608)['absent_from_new_snapshot']===1,'unresolved absence survives another snapshot');
    check($sync->status()['absent_offer_ids_sample']===['2'],'unresolved ID survives another snapshot');
    check($sync->acknowledgeAbsent('2')['absent_from_new_snapshot']===0,'explicit local acknowledgment clears absence');
    touch($dir.'/feed.xml',$now+14);
    check($sync->run($now+609)['absent_from_new_snapshot']===0,'acknowledged absence remains cleared');
    file_put_contents($dir.'/feed.xml',$makeXml('125.96 DKK'));
    touch($dir.'/feed.xml',$now+15);
    check($sync->run($now+610)['absent_from_new_snapshot']===0,'offer returns');
    file_put_contents($dir.'/feed.xml',$makeXml('125.96 DKK','shop.example',null));
    touch($dir.'/feed.xml',$now+16);
    check($sync->run($now+611)['absent_from_new_snapshot']===1,'subsequent absence detected again');
    file_put_contents($dir.'/feed.xml',$makeXml('125.96 DKK'));
    touch($dir.'/feed.xml',$now+17);
    check($sync->run($now+612)['absent_from_new_snapshot']===0,'reappearance resolves without acknowledgment');
    rejected(static fn()=>MerchantApiSync::validateConfig(array_replace($raw,['feed_label'=>'DK_S7'])),'unsupported underscore rejected');

    check(count(array_filter($calls,static fn($call)=>str_contains($call[1],'productInputs:insert')))===$beforePosts,'conflict and removal never write');
    // Different store or language or currency has different scope state.
    $raw['store_id']=8;
    $other = new MerchantApiSync(MerchantApiSync::validateConfig($raw),$dir,$transport);
    rejected(static fn()=>$other->run($now+605),'same target cannot be reused by another store');
    $raw['store_id']=7;
    $raw['feed_label']='WRONG-LABEL';
    $wrongSource = new MerchantApiSync(MerchantApiSync::validateConfig($raw),$dir,$transport);
    rejected(static fn()=>$wrongSource->run($now+608),'wrong source configuration rejected before insert');
    touch($dir.'/feed.xml',$now-4000);
    rejected(static fn()=>$sync->run($now+609),'stale snapshot rejected');
    file_put_contents($dir.'/feed.xml',$makeXml('125.95 EUR'));
    rejected(static fn()=>$sync->preview(),'wrong currency rejected');
    file_put_contents($dir.'/feed.xml',$makeXml('125.95 DKK','other.example'));
    rejected(static fn()=>$sync->preview(),'wrong store rejected');
    file_put_contents($dir.'/feed.xml',$makeXml('125.95 DKK','shop.example','1'));
    rejected(static fn()=>$sync->preview(),'duplicate id rejected');
    file_put_contents($dir.'/feed.xml','<!DOCTYPE rss SYSTEM "file:///etc/passwd">'.$makeXml());
    rejected(static fn()=>$sync->preview(),'DOCTYPE rejected');
    // Actual queue counts for larger settings, with a fully isolated fixture and mock Google transport.
    $batchDir=$dir.'/larger-batches'; mkdir($batchDir,0700);
    $fixture=$makeXml();
    $itemStart=strpos($fixture,'<item>'); $itemEnd=strpos($fixture,'</item>')+7;
    $template=substr($fixture,$itemStart,$itemEnd-$itemStart);
    $items='';
    for ($i=1;$i<=325;$i++) {
        $items.=str_replace(['<g:id>1</g:id>','Product 1','/shop/p1'],['<g:id>'.$i.'</g:id>','Product '.$i,'/shop/p'.$i],$template);
    }
    file_put_contents($batchDir.'/feed.xml',substr($fixture,0,$itemStart).$items.'</channel></rss>'); chmod($batchDir.'/feed.xml',0600);
    file_put_contents($batchDir.'/key.json',file_get_contents($dir.'/key.json')); chmod($batchDir.'/key.json',0600);
    $batchConfig=array_replace($config,['enabled'=>true,'batch_size'=>100]);
    $seen=[];
    $mock=static function($method,$url,$headers,$body) use (&$seen): array {
        if (str_contains($url,'oauth2.googleapis.com')) $payload=['access_token'=>'mock'];
        elseif (str_contains($url,'datasources/v1')) $payload=['name'=>'accounts/123/dataSources/456','input'=>'API','primaryProductDataSource'=>['feedLabel'=>'DK-S7','contentLanguage'=>'en']];
        elseif ($method==='GET') return ['status'=>404,'body'=>'{}','retry_after'=>0];
        else { $item=json_decode($body,true); $seen[]=$item['offerId']; $payload=['offerId'=>$item['offerId'],'feedLabel'=>'DK-S7','contentLanguage'=>'en']; }
        return ['status'=>200,'body'=>json_encode($payload),'retry_after'=>0];
    };
    $first=(new MerchantApiSync($batchConfig,$batchDir,$mock))->run(time());
    check($first['sent']===100 && $first['processed']===100,'100-product batch limit');
    $second=(new MerchantApiSync(array_replace($batchConfig,['batch_size'=>200]),$batchDir,$mock))->run(time());
    check($second['sent']===200 && $second['processed']===300,'200-product batch and durable resume');
    $last=(new MerchantApiSync(array_replace($batchConfig,['batch_size'=>200]),$batchDir,$mock))->run(time());
    check($last['status']==='complete' && $last['sent']===25 && count(array_unique($seen))===325 && count($seen)===325,'325 total unique sends, no duplicate');
    echo "PASS: Merchant API mapping, scope, OFF/dry-run, JWT, source validation, bounded sync, dedup, restart, backoff, ownership conflicts, removed offer warnings, stale snapshots and XML rejection.\n";
} finally { removeTree($dir); }
