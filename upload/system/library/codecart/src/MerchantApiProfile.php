<?php
namespace CodeCart\Core;

require_once __DIR__.'/MerchantApiSync.php';

/** Private configuration shared by the admin page and the scheduled CLI worker. */
final class MerchantApiProfile {
    private const MAX_BYTES = 52428800;
    private const INVENTORY_INTERVAL = 43200;
    private const CATALOG_INTERVAL = 86400;
    private const SCHEDULE_TOLERANCE = 300;
    private const MAX_RUN_SECONDS = 1800;
    private const NS = 'http://base.google.com/ns/1.0';
    private string $name;

    public function __construct(private string $directory, private int $store, private string $locale) {
        if ($store < 0 || !preg_match('/^[a-z]{2}(?:-[a-z0-9]{2,8})?$/D', $locale)) {
            throw new \RuntimeException('Invalid profile.');
        }
        $this->name = 's'.$store.'-'.$locale;
    }

    public static function directory(string $storage, string $webRoot, string $documentRoot = ''): string {
        $base = realpath($storage);
        if ($base === false || !is_dir($base) || is_link($storage)) {
            throw new \RuntimeException('Private storage is unavailable.');
        }
        foreach (array_filter([$webRoot,$documentRoot]) as $root) {
            $public = realpath($root);
            if ($public === false || $base === $public || str_starts_with($base,rtrim($public,'/').'/')) {
                throw new \RuntimeException('Move DIR_STORAGE outside the public web root.');
            }
        }
        $dir = $base.'/merchant-api';
        if (is_link($dir) || (file_exists($dir) && (!is_dir($dir) || (fileperms($dir)&0077)!==0))) {
            throw new \RuntimeException('Merchant API storage must be a private directory (0700).');
        }
        return $dir;
    }

    public function configPath(): string { return $this->directory.'/'.$this->name.'.json'; }
    public function keyName(): string { return $this->name.'-key.json'; }
    public function snapshotName(): string { return $this->name.'-feed.xml'; }

    private function ensureDirectory(): void {
        if (!is_dir($this->directory) && !mkdir($this->directory,0700)) {
            throw new \RuntimeException('Cannot create private Merchant API storage.');
        }
        if (is_link($this->directory) || (fileperms($this->directory)&0077)!==0) {
            throw new \RuntimeException('Merchant API storage must be private.');
        }
    }

    private function locked(callable $fn): array {
        $this->ensureDirectory();
        $path=$this->directory.'/'.$this->name.'.lock';
        if (is_link($path)) { throw new \RuntimeException('Invalid profile lock.'); }
        $lock=fopen($path,'c');
        if ($lock===false) { throw new \RuntimeException('Cannot lock Merchant API profile.'); }
        try {
            if (!chmod($path,0600) || !flock($lock,LOCK_EX|LOCK_NB)) {
                throw new \RuntimeException('Merchant API profile is busy; retry later.');
            }
            return $fn();
        } finally { fclose($lock); }
    }

    private static function atomicFile(string $path,string $contents): void {
        $temp=tempnam(dirname($path),'.merchant-');
        if ($temp===false) { throw new \RuntimeException('Cannot create private file.'); }
        try {
            if (!chmod($temp,0600) || file_put_contents($temp,$contents)!==strlen($contents) || !rename($temp,$path)) {
                throw new \RuntimeException('Cannot save private file.');
            }
        } finally { if (is_file($temp)) { unlink($temp); } }
    }

    private static function privateFile(string $path,int $limit): bool {
        clearstatcache(true,$path);
        return is_file($path) && !is_link($path) && is_readable($path) && (fileperms($path)&0077)===0 && filesize($path)<=$limit;
    }

    public function read(): ?array {
        $path=$this->configPath();
        if (!file_exists($path) && !is_link($path)) { return null; }
        if (!self::privateFile($path,65536)) { throw new \RuntimeException('Invalid private profile file.'); }
        $raw=json_decode((string)file_get_contents($path),true);
        if (!is_array($raw) || ($raw['locale'] ?? '')!==$this->locale) { throw new \RuntimeException('Invalid profile JSON.'); }
        $raw['max_snapshot_age_seconds']=self::CATALOG_INTERVAL;
        $config=MerchantApiSync::validateConfig($raw);
        if ($config['store_id']!==$this->store || $config['content_language']!==substr($this->locale,0,2) ||
            ($config['snapshot_locale'] ?? '')!==$this->locale || $config['service_account']!==$this->keyName() || $config['snapshot']!==$this->snapshotName()) {
            throw new \RuntimeException('Profile identity mismatch.');
        }
        return $config+['locale'=>$this->locale];
    }

    public function keyReady(): bool {
        return self::privateFile($this->directory.'/'.$this->keyName(),65536);
    }

    private static function validateKey(string $json): void {
        $key=json_decode($json,true);
        if (strlen($json)>65536 || !is_array($key) || ($key['type'] ?? '')!=='service_account' ||
            !is_string($key['client_email'] ?? null) || !filter_var($key['client_email'],FILTER_VALIDATE_EMAIL) ||
            !is_string($key['private_key'] ?? null)) {
            throw new \RuntimeException('Invalid service account JSON.');
        }
        $private=openssl_pkey_get_private($key['private_key']);
        if ($private===false || (openssl_pkey_get_details($private)['type'] ?? null)!==OPENSSL_KEYTYPE_RSA) {
            throw new \RuntimeException('A valid RSA service account key is required.');
        }
    }

    public function save(array $input,?string $key = null): array {
        return $this->locked(function() use ($input,$key): array {
            $raw=$input;
            $raw['store_id']=$this->store;
            $raw['content_language']=substr($this->locale,0,2);
            $raw['snapshot_locale']=$this->locale;
            $raw['snapshot']=$this->snapshotName();
            $raw['service_account']=$this->keyName();
            $raw['max_snapshot_age_seconds']=self::CATALOG_INTERVAL;
            $previous=$this->read();
            $raw['migration_confirmed']=($input['confirmed'] ?? false)===true || ($previous && $previous['enabled'] &&
                ($previous['migration_source_id'] ?? '')===($raw['migration_source_id'] ?? '') && !empty($previous['migration_confirmed']));
            $config=MerchantApiSync::validateConfig($raw)+['locale'=>$this->locale];
            if ($previous && $previous['enabled'] && $config['enabled']) {
                foreach (['store_url','account_id','data_source_id','feed_label','currency','migration_source_id'] as $field) {
                    if (($previous[$field] ?? '')!==($config[$field] ?? '')) {
                        throw new \RuntimeException('Disable the profile before changing its destination.');
                    }
                }
            }
            if ($key!==null) { self::validateKey($key); }
            if ($config['enabled']) {
                if (!$previous || !$previous['enabled']) {
                    if (($input['confirmed'] ?? false)!==true) { throw new \RuntimeException('Confirm exclusive API source ownership before enabling.'); }
                    $preview=(new MerchantApiSync($config,$this->directory))->preview();
                    if ($preview['products']<1 || !$this->freshSnapshot(21600)) { throw new \RuntimeException('Preview a fresh, non-empty snapshot first.'); }
                }
                if ($key===null && !$this->keyReady()) { throw new \RuntimeException('Service account key is missing.'); }
            }
            if ($key!==null) { self::atomicFile($this->directory.'/'.$this->keyName(),$key); }
            self::atomicFile($this->configPath(),json_encode($config,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)."\n");
            return ['status'=>'saved'];
        });
    }

    private function freshSnapshot(int $age): bool {
        $path=$this->directory.'/'.$this->snapshotName();
        return self::privateFile($path,self::MAX_BYTES) && filemtime($path)<=time()+60 && time()-filemtime($path)<$age;
    }

    private function catalogMarker(): string { return $this->directory.'/'.$this->name.'-catalog.json'; }

    private function catalogTime(): int {
        $path=$this->catalogMarker();
        if (!self::privateFile($path,4096)) return 0;
        $meta=json_decode((string)file_get_contents($path),true);
        $time=$meta['time'] ?? 0;
        return is_int($time) && $time<=time()+60 ? $time : 0;
    }

    public function feedUrl(array $config): string {
        return $config['store_url'].'index.php?route=extension/feed/google_base&lang='.rawurlencode($this->locale);
    }

    /** Fetch only the configured storefront feed; no redirects or arbitrary target fields. */
    private static function download(string $url,$handle): void {
        if (!extension_loaded('curl')) { throw new \RuntimeException('PHP cURL is required.'); }
        $curl=curl_init($url);
        if ($curl===false) { throw new \RuntimeException('Cannot initialize native feed download.'); }
        $bytes=0;
        try {
            $options=[CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,
                CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>90,CURLOPT_NOSIGNAL=>true,
                CURLOPT_WRITEFUNCTION=>static function($ch,string $chunk) use ($handle,&$bytes): int {
                    $bytes+=strlen($chunk);
                    if ($bytes>self::MAX_BYTES) { return 0; }
                    $written=fwrite($handle,$chunk);
                    return $written===false ? 0 : $written;
                }];
            if (defined('CURLOPT_PROTOCOLS_STR')) { $options[CURLOPT_PROTOCOLS_STR]='HTTPS'; }
            else { $options[CURLOPT_PROTOCOLS]=CURLPROTO_HTTPS; }
            if (!curl_setopt_array($curl,$options) || curl_exec($curl)===false || curl_getinfo($curl,CURLINFO_RESPONSE_CODE)!==200) {
                throw new \RuntimeException('Native XML feed unavailable; check its status, language and HTTPS.');
            }
        } finally { unset($curl); }
    }

    private function refresh(array $config,?callable $download): array {
        $name='refresh-'.bin2hex(random_bytes(12)).'.xml';
        $path=$this->directory.'/'.$name;
        $handle=fopen($path,'xb');
        if ($handle===false) { throw new \RuntimeException('Cannot create feed snapshot.'); }
        try {
            if (!chmod($path,0600)) { throw new \RuntimeException('Cannot restrict snapshot permissions.'); }
            ($download ?? [self::class,'download'])($this->feedUrl($config),$handle);
            if (!fflush($handle)) { throw new \RuntimeException('Cannot flush snapshot.'); }
            fclose($handle); $handle=null;
            $check=$config; $check['snapshot']=$name;
            $preview=(new MerchantApiSync($check,$this->directory))->preview();
            if ($preview['products']<1) { throw new \RuntimeException('Empty snapshot; previous catalogue retained.'); }
            if (!rename($path,$this->directory.'/'.$this->snapshotName())) { throw new \RuntimeException('Cannot publish snapshot.'); }
            self::atomicFile($this->catalogMarker(),json_encode(['time'=>time()],JSON_THROW_ON_ERROR));
            return $preview;
        } finally {
            if (is_resource($handle)) { fclose($handle); }
            if (is_file($path)) { unlink($path); }
        }
    }

    /** Read a compact native inventory response or the validated cached catalogue one item at a time. */
    private function readItems(string $path,bool $inventory,callable $consume): int {
        if (!self::privateFile($path,self::MAX_BYTES)) { throw new \RuntimeException('Invalid private snapshot.'); }
        $reader=new \XMLReader();
        $previous=libxml_use_internal_errors(true);
        libxml_clear_errors();
        $seen=[]; $count=0; $rss=false; $channel=false; $language=null; $marker=false;
        try {
            if (!$reader->open($path,null,LIBXML_NONET)) { throw new \RuntimeException('Cannot open snapshot XML.'); }
            $reader->setParserProperty(\XMLReader::LOADDTD,false);
            $reader->setParserProperty(\XMLReader::SUBST_ENTITIES,false);
            while ($reader->read()) {
                if ($reader->nodeType===\XMLReader::DOC_TYPE) { throw new \RuntimeException('DOCTYPE is not accepted.'); }
                if ($reader->nodeType!==\XMLReader::ELEMENT) continue;
                if ($reader->depth===0 && $reader->name==='rss') $rss=true;
                if ($rss && $reader->depth===1 && $reader->name==='channel') $channel=true;
                if (!$channel || $reader->depth!==2) continue;
                if ($reader->name==='language') {
                    if ($language!==null) throw new \RuntimeException('Duplicate snapshot language.');
                    $language=trim($reader->readString());
                } elseif ($reader->name==='inventory') {
                    if (!$inventory || $marker || $reader->readString()!=='1') throw new \RuntimeException('Invalid inventory marker.');
                    $marker=true;
                } elseif ($reader->name==='item') {
                    if ($language!==$this->locale || ($inventory && !$marker)) throw new \RuntimeException('Invalid inventory snapshot identity.');
                    $xml=$reader->readOuterXml();
                    if (strlen($xml)>131072) throw new \RuntimeException('Oversized product record.');
                    $item=simplexml_load_string($xml,'SimpleXMLElement',LIBXML_NONET);
                    if ($item===false) throw new \RuntimeException('Invalid snapshot item.');
                    $g=$item->children(self::NS); $id=trim((string)$g->id);
                    if (!preg_match('/^[1-9][0-9]{0,18}$/D',$id) || count($g->id)!==1 || isset($seen[$id]) || ++$count>100000) throw new \RuntimeException('Invalid or duplicate inventory product ID.');
                    $seen[$id]=true;
                    $consume($id,$item,$g);
                }
            }
            if (!$channel || $language!==$this->locale || ($inventory && !$marker) || libxml_get_errors()) throw new \RuntimeException('Invalid or incomplete inventory snapshot.');
            return $count;
        } finally { $reader->close(); libxml_clear_errors(); libxml_use_internal_errors($previous); }
    }

    private function refreshInventory(array $config,?callable $download): array {
        $input=$this->directory.'/inventory-'.bin2hex(random_bytes(12)).'.xml';
        $name='refresh-'.bin2hex(random_bytes(12)).'.xml';
        $output=$this->directory.'/'.$name;
        $in=fopen($input,'xb'); $out=null;
        if ($in===false) throw new \RuntimeException('Cannot create inventory snapshot.');
        try {
            if (!chmod($input,0600)) throw new \RuntimeException('Cannot restrict inventory snapshot.');
            ($download ?? [self::class,'download'])($this->feedUrl($config).'&inventory=1',$in);
            if (!fflush($in)) throw new \RuntimeException('Cannot flush inventory snapshot.');
            fclose($in); $in=null;
            $prices=[];
            $count=$this->readItems($input,true,static function($id,$item,$g) use (&$prices,$config): void {
                $values=[];
                foreach (['price','sale_price','availability'] as $field) {
                    if (count($g->{$field})>1) throw new \RuntimeException('Duplicate inventory field.');
                    $values[$field]=trim((string)$g->{$field});
                }
                foreach (['price','sale_price'] as $field) {
                    if ($field==='sale_price' && $values[$field]==='') continue;
                    if (!preg_match('/^[0-9]{1,12}(?:\.[0-9]{1,6})? '.preg_quote($config['currency'],'/').'$/D',$values[$field])) throw new \RuntimeException('Invalid inventory price or currency.');
                }
                if (!in_array($values['availability'],['in_stock','out_of_stock','preorder','backorder'],true)) throw new \RuntimeException('Invalid inventory availability.');
                $prices[$id]=$values;
            });
            if ($count<1) throw new \RuntimeException('Empty inventory; previous catalogue retained.');
            $out=fopen($output,'xb');
            if ($out===false || !chmod($output,0600)) throw new \RuntimeException('Cannot create merged snapshot.');
            $bytes=0;
            $write=static function(string $value) use ($out,&$bytes): void {
                $bytes+=strlen($value);
                if ($bytes>self::MAX_BYTES || fwrite($out,$value)!==strlen($value)) throw new \RuntimeException('Cannot write merged inventory snapshot.');
            };
            $write('<?xml version="1.0" encoding="UTF-8"?><rss xmlns:g="'.self::NS.'"><channel><language>'.$this->locale.'</language>');
            $this->readItems($this->directory.'/'.$this->snapshotName(),false,static function($id,$item,$g) use (&$prices,$write): void {
                // New IDs wait for the full catalogue. Missing IDs are reviewed, never remotely deleted here.
                if (!isset($prices[$id])) return;
                $values=$prices[$id];
                if ((string)$g->availability!==$values['availability']) unset($g->availability_date);
                foreach ($values as $field=>$value) {
                    unset($g->{$field});
                    if ($value!=='') $item->addChild('g:'.$field,$value,self::NS);
                }
                $xml=$item->asXML();
                if ($xml===false) throw new \RuntimeException('Cannot serialize inventory item.');
                $write(preg_replace('/^<\?xml[^?]*\?>\s*/','',$xml));
                unset($prices[$id]);
            });
            $write('</channel></rss>');
            if (!fflush($out)) throw new \RuntimeException('Cannot flush merged snapshot.');
            fclose($out); $out=null;
            $check=$config; $check['snapshot']=$name;
            $preview=(new MerchantApiSync($check,$this->directory))->preview();
            if ($preview['products']<1) throw new \RuntimeException('No existing catalogue items matched inventory; previous catalogue retained.');
            if (!rename($output,$this->directory.'/'.$this->snapshotName())) throw new \RuntimeException('Cannot publish updated inventory snapshot.');
            return $preview;
        } finally {
            if (is_resource($in)) fclose($in);
            if (is_resource($out)) fclose($out);
            foreach ([$input,$output] as $path) if (is_file($path)) unlink($path);
        }
    }

    public function preview(?callable $download=null): array {
        return $this->locked(function() use ($download): array {
            $config=$this->read();
            if ($config===null) { throw new \RuntimeException('Save the profile first.'); }
            return $this->refresh($config,$download);
        });
    }

    public function checkConnection(?callable $transport=null): array {
        return $this->locked(function() use ($transport): array {
            $config=$this->read();
            if ($config===null) { throw new \RuntimeException('Save the profile first.'); }
            return (new MerchantApiSync($config,$this->directory,$transport))->checkConnection();
        });
    }

    public function tick(?callable $download=null,?callable $transport=null,bool $force=false,bool $drain=false): array {
        // OFF performs no operational writes or network calls.
        $config=$this->read();
        if ($config===null || !$config['enabled']) { return ['status'=>'disabled']; }
        if ($drain) {
            $started=microtime(true); $sent=0;
            do {
                // Release the profile lock between batches so the administrator can stop the run.
                $result=$this->tick($download,$transport,$force);
                $force=false;
                $sent+=(int)($result['sent'] ?? 0);
                if ($result['status']!=='ready' || microtime(true)-$started>=self::MAX_RUN_SECONDS) break;
                usleep(100000);
            } while (true);
            $result['sent']=$sent;
            return $result;
        }
        return $this->locked(function() use ($download,$transport,$force): array {
            $config=$this->read();
            if ($config===null || !$config['enabled']) { return ['status'=>'disabled']; }
            try {
                $sync=new MerchantApiSync($config,$this->directory,$transport);
                $status=$sync->status();
                $resume=isset($status['processed'],$status['products']) && $status['processed']<$status['products'];
                $catalogDue=time()-$this->catalogTime()>=self::CATALOG_INTERVAL-self::SCHEDULE_TOLERANCE;
                if (($force && !$resume && isset($status['processed'])) || $catalogDue || !$this->freshSnapshot(self::CATALOG_INTERVAL)) {
                    $this->refresh($config,$download);
                } elseif (!$this->freshSnapshot(self::INVENTORY_INTERVAL-self::SCHEDULE_TOLERANCE)) {
                    $this->refreshInventory($config,$download);
                }
                $result=$sync->run(time(),true);
                self::atomicFile($this->directory.'/'.$this->name.'-worker.json',json_encode(['time'=>time(),'status'=>$result['status']],JSON_THROW_ON_ERROR));
                return $result;
            } catch (\RuntimeException $e) {
                // Do not persist provider payloads or arbitrary exception messages.
                self::atomicFile($this->directory.'/'.$this->name.'-worker.json',json_encode(['time'=>time(),'status'=>'error'],JSON_THROW_ON_ERROR));
                throw $e;
            }
        });
    }

    public function acknowledgeAbsent(string $id): array {
        return $this->locked(function() use ($id): array {
            $config=$this->read();
            if ($config===null) { throw new \RuntimeException('Save the profile first.'); }
            return (new MerchantApiSync($config,$this->directory))->acknowledgeAbsent($id);
        });
    }

    public function report(): array {
        $config=$this->read();
        if ($config===null) { return ['status'=>'not_configured','key_ready'=>false]; }
        $state=(new MerchantApiSync($config,$this->directory))->status();
        $worker=$this->directory.'/'.$this->name.'-worker.json';
        $meta=self::privateFile($worker,4096)?json_decode((string)file_get_contents($worker),true):[];
        $snapshot=$this->directory.'/'.$this->snapshotName();
        return array_replace($state,['key_ready'=>$this->keyReady(),'snapshot_time'=>self::privateFile($snapshot,self::MAX_BYTES)?filemtime($snapshot):0,
            'catalog_time'=>$this->catalogTime(),'snapshot_stale'=>!$this->freshSnapshot(self::INVENTORY_INTERVAL+3600),'worker_time'=>(int)($meta['time'] ?? 0),
            'worker_status'=>(string)($meta['status'] ?? ''),'worker_stale'=>$config['enabled'] && time()-(int)($meta['time'] ?? 0)>self::INVENTORY_INTERVAL+3600]);
    }
}
