<?php
namespace CodeCart\Core;

require_once __DIR__.'/MerchantApiSync.php';

/** Private configuration shared by the admin page and the scheduled CLI worker. */
final class MerchantApiProfile {
    private const MAX_BYTES = 52428800;
    private const EXPORT_INTERVAL = 900;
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
            $raw['max_snapshot_age_seconds']=21600;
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
            return $preview;
        } finally {
            if (is_resource($handle)) { fclose($handle); }
            if (is_file($path)) { unlink($path); }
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

    public function tick(?callable $download=null,?callable $transport=null,bool $force=false): array {
        // OFF performs no operational writes or network calls.
        $config=$this->read();
        if ($config===null || !$config['enabled']) { return ['status'=>'disabled']; }
        return $this->locked(function() use ($download,$transport,$force): array {
            $config=$this->read();
            if ($config===null || !$config['enabled']) { return ['status'=>'disabled']; }
            try {
                if ($force || !$this->freshSnapshot(self::EXPORT_INTERVAL)) { $this->refresh($config,$download); }
                $result=(new MerchantApiSync($config,$this->directory,$transport))->run(time());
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
            'snapshot_stale'=>!$this->freshSnapshot(21600),'worker_time'=>(int)($meta['time'] ?? 0),
            'worker_status'=>(string)($meta['status'] ?? ''),'worker_stale'=>$config['enabled'] && time()-(int)($meta['time'] ?? 0)>900]);
    }
}
