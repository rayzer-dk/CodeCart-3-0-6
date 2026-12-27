<?php
namespace CodeCart\Core;

/**
 * Optional Merchant API v1 publisher for a trusted, locally exported Merchant XML
 * snapshot. The feed is the source of truth; never regenerate its pricing here.
 */
final class MerchantApiSync {
    private const MAX_BYTES = 52428800;
    private const MAX_PRODUCTS = 100000;
    private const REFRESH_SECONDS = 2160000; // 25 days, before ordinary 30-day expiration.
    private const NS = 'http://base.google.com/ns/1.0';

    private array $config;
    private string $directory;
    private string $scope;
    private string $target;
    private $transport;
    private ?string $token = null;
    private bool $sourceChecked = false;
    private bool $migrationSourceChecked = false;

    public function __construct(array $config, string $directory, ?callable $transport = null) {
        $this->config = self::validateConfig($config);
        $this->directory = rtrim($directory, DIRECTORY_SEPARATOR);
        if (!is_dir($this->directory) || is_link($this->directory) || (fileperms($this->directory) & 0077) !== 0) {
            throw new \RuntimeException('Merchant API requires a private (0700) configuration directory.');
        }
        // Scope includes all identities that change the meaning of the published data.
        $this->scope = hash('sha256', json_encode(array_values(array_intersect_key($this->config, array_flip([
            'store_id','store_url','account_id','data_source_id','content_language','feed_label','currency'
        ]))), JSON_THROW_ON_ERROR));
        // Product identity is scoped by account, language and feed label, NOT data source.
        $this->target = hash('sha256', $this->config['account_id'].'|'.$this->config['content_language'].'|'.$this->config['feed_label']);
        $this->transport = $transport ?? [self::class,'http'];
    }

    public static function validateConfig(array $raw): array {
        $config = [];
        $config['enabled'] = ($raw['enabled'] ?? false) === true;
        if (!isset($raw['store_id']) || !is_int($raw['store_id']) || $raw['store_id'] < 0) {
            throw new \RuntimeException('Invalid store_id.');
        }
        $config['store_id'] = $raw['store_id'];
        foreach ([
            'account_id'=>'/^[1-9][0-9]{0,18}$/D',
            'data_source_id'=>'/^[1-9][0-9]{0,18}$/D',
            'content_language'=>'/^[a-z]{2}$/D',
            'feed_label'=>'/^[A-Z0-9-]{1,20}$/D',
            'currency'=>'/^[A-Z]{3}$/D',
            'snapshot'=>'/^[a-zA-Z0-9][a-zA-Z0-9._-]{0,127}\.xml$/D',
            'service_account'=>'/^[a-zA-Z0-9][a-zA-Z0-9._-]{0,127}\.json$/D'
        ] as $key=>$pattern) {
            if (!isset($raw[$key]) || !is_string($raw[$key]) || !preg_match($pattern, $raw[$key])) {
                throw new \RuntimeException('Invalid '.$key.'.');
            }
            $config[$key] = $raw[$key];
        }
        $migration=$raw['migration_source_id'] ?? '';
        if (!is_string($migration) || ($migration!=='' && (!preg_match('/^[1-9][0-9]{0,18}$/D',$migration) || $migration===$config['data_source_id']))) {
            throw new \RuntimeException('Invalid old XML source ID.');
        }
        if ($migration!=='') {
            $config['migration_source_id']=$migration;
            $config['migration_confirmed']=($raw['migration_confirmed'] ?? false)===true;
            if ($config['enabled'] && !$config['migration_confirmed']) { throw new \RuntimeException('Confirm that the original XML uploads have stopped before migration.'); }
        }
        if (isset($raw['snapshot_locale'])) {
            if (!is_string($raw['snapshot_locale']) || !preg_match('/^[a-z]{2}(?:-[a-z0-9]{2,8})?$/D',$raw['snapshot_locale']) ||
                substr($raw['snapshot_locale'],0,2)!==$config['content_language']) {
                throw new \RuntimeException('Invalid snapshot language.');
            }
            $config['snapshot_locale']=$raw['snapshot_locale'];
        }
        $url = $raw['store_url'] ?? '';
        if (!is_string($url) || !self::validUrl($url) || parse_url($url, PHP_URL_SCHEME) !== 'https'
            || parse_url($url, PHP_URL_QUERY) !== null) {
            throw new \RuntimeException('store_url must be the canonical HTTPS store root.');
        }
        $config['store_url'] = rtrim($url,'/').'/';
        foreach (['batch_size'=>[1,200,50],'max_snapshot_age_seconds'=>[300,86400,3600]] as $key=>$range) {
            $value = $raw[$key] ?? $range[2];
            if (!is_int($value) || $value < $range[0] || $value > $range[1]) {
                throw new \RuntimeException('Invalid '.$key.'.');
            }
            $config[$key] = $value;
        }
        return $config;
    }

    private static function validUrl(string $url): bool {
        if (strlen($url)>2000 || !filter_var($url,FILTER_VALIDATE_URL) || preg_match('/[\x00-\x20\x7f]/',$url)) { return false; }
        $p = parse_url($url);
        return is_array($p) && in_array($p['scheme'] ?? '',['http','https'],true)
            && !empty($p['host']) && !isset($p['user']) && !isset($p['pass'])
            && !isset($p['fragment']);
    }

    private function matchesStore(string $url): bool {
        if (!self::validUrl($url)) { return false; }
        $store = parse_url($this->config['store_url']);
        $candidate = parse_url($url);
        if ($candidate === false || $store === false) { return false; }
        $path = $candidate['path'] ?? '/';
        // Do not mistake a different store's /shop2/ for /shop/ or accept traversal.
        if (preg_match('~(?:^|/)\.\.?(?:/|$)|%2e|%2f|%5c|\\\\~i',$path)) { return false; }
        return ($candidate['scheme'] ?? '') === ($store['scheme'] ?? '')
            && strtolower($candidate['host'] ?? '') === strtolower($store['host'] ?? '')
            && ($candidate['port'] ?? 443) === ($store['port'] ?? 443)
            && str_starts_with($path,$store['path'] ?? '/');
    }

    private function price(string $price): array {
        if (!preg_match('/^([0-9]{1,12})(?:\.([0-9]{1,6}))? ([A-Z]{3})$/D',$price,$m) || $m[3] !== $this->config['currency']) {
            throw new \RuntimeException('Invalid price or currency mismatch in snapshot.');
        }
        // Avoid floating point rounding and integer overflow on price conversion.
        $micros = ltrim($m[1].str_pad($m[2] ?? '',6,'0'),'0');
        return ['amountMicros'=>$micros === '' ? '0' : $micros,'currencyCode'=>$m[3]];
    }

    private static function gText(\SimpleXMLElement $item, string $key): string {
        return trim((string)$item->children(self::NS)->{$key});
    }

    private function item(\SimpleXMLElement $item): array {
        $id = self::gText($item,'id');
        if (!preg_match('/^[1-9][0-9]{0,18}$/D',$id)) { throw new \RuntimeException('Invalid native product identifier.'); }
        $attrs = [
            'title'=>trim((string)$item->title),
            'description'=>trim((string)$item->description),
            'link'=>trim((string)$item->link),
            'imageLink'=>self::gText($item,'image_link')
        ];
        if ($attrs['title']==='' || mb_strlen($attrs['title'],'UTF-8')>150 || $attrs['description']==='' ||
            mb_strlen($attrs['description'],'UTF-8')>5000 || !$this->matchesStore($attrs['link']) ||
            !self::validUrl($attrs['imageLink'])) {
            throw new \RuntimeException('Missing required product data or wrong storefront URL.');
        }
        $availability = strtoupper(self::gText($item,'availability'));
        $condition = strtoupper(self::gText($item,'condition'));
        if (!in_array($availability,['IN_STOCK','OUT_OF_STOCK','PREORDER','BACKORDER'],true) ||
            !in_array($condition,['NEW','USED','REFURBISHED'],true)) {
            throw new \RuntimeException('Invalid product availability or condition.');
        }
        $attrs['availability']=$availability;
        if (in_array($availability,['PREORDER','BACKORDER'],true)) {
            $date=self::gText($item,'availability_date');
            if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})$/D',$date)) {
                $parsed=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP',$date);
                $errors=\DateTimeImmutable::getLastErrors();
                if ($parsed!==false && ($errors===false || ($errors['warning_count']===0 && $errors['error_count']===0))) {
                    $attrs['availabilityDate']=$parsed->format(DATE_RFC3339);
                }
            }
        }
        $attrs['condition']=$condition;
        $attrs['price']=$this->price(self::gText($item,'price'));
        $sale=self::gText($item,'sale_price');
        if ($sale!=='') {
            $salePrice=$this->price($sale);
            $normal=$attrs['price']['amountMicros']; $discount=$salePrice['amountMicros'];
            if (strlen($discount)>strlen($normal) || (strlen($discount)===strlen($normal) && strcmp($discount,$normal)>=0)) {
                throw new \RuntimeException('Invalid sale price.');
            }
            $attrs['salePrice']=$salePrice;
        }
        foreach ([
            'brand'=>'brand','mpn'=>'mpn','google_product_category'=>'googleProductCategory','item_group_id'=>'itemGroupId',
            'item_group_title'=>'itemGroupTitle','color'=>'color','size'=>'size','material'=>'material','pattern'=>'pattern'
        ] as $xml=>$field) {
            $text=self::gText($item,$xml);
            if ($text!=='') { $attrs[$field]=$text; }
        }
        foreach (['gtin'=>'gtins','additional_image_link'=>'additionalImageLinks','product_type'=>'productTypes'] as $xml=>$field) {
            $values=[];
            foreach ($item->children(self::NS)->{$xml} as $node) {
                $text=trim((string)$node);
                if ($text==='' || ($xml==='additional_image_link' && !self::validUrl($text))) { continue; }
                if ($xml==='gtin' && !self::validGtin($text)) { continue; }
                $values[]=$text;
            }
            if ($values) { $attrs[$field]=array_values(array_unique($values)); }
        }
        $options=[];
        foreach ($item->children(self::NS)->variant_option as $option) {
            $name=self::gText($option,'name'); $value=self::gText($option,'value');
            if ($name==='' || $value==='' || count($options)>=5) { throw new \RuntimeException('Invalid variant options.'); }
            $options[]=['name'=>$name,'value'=>$value];
        }
        if ($options) { $attrs['variantOptions']=$options; }
        return ['offerId'=>$id,'contentLanguage'=>$this->config['content_language'],'feedLabel'=>$this->config['feed_label'],'productAttributes'=>$attrs];
    }

    private static function validGtin(string $value): bool {
        if (!ctype_digit($value) || !in_array(strlen($value),[8,12,13,14],true) || trim($value,'0')==='') { return false; }
        $sum=0; $factor=3;
        for ($i=strlen($value)-2;$i>=0;--$i) { $sum+=(int)$value[$i]*$factor; $factor=4-$factor; }
        return (10-$sum%10)%10===(int)$value[strlen($value)-1];
    }

    private function privateFile(string $name, int $max): string {
        $file = $this->directory.'/'.$name;
        clearstatcache(true,$file);
        if (!is_file($file) || is_link($file) || !is_readable($file) || (fileperms($file)&0077)!==0
            || filesize($file)>$max) {
            throw new \RuntimeException('Missing, oversized or non-private Merchant API input file.');
        }
        return $file;
    }

    private function snapshotInfo(): array {
        $file=$this->privateFile($this->config['snapshot'],self::MAX_BYTES);
        $stat=stat($file);
        if ($stat===false) { throw new \RuntimeException('Missing snapshot metadata.'); }
        return ['path'=>$file,'mtime'=>$stat['mtime'],'identity'=>$stat['ino'].':'.$stat['size'].':'.$stat['mtime'].':'.$stat['ctime']];
    }

    private function eachItem(callable $consume): int {
        if (!class_exists(\XMLReader::class) || !function_exists('simplexml_load_string')) {
            throw new \RuntimeException('PHP XMLReader and SimpleXML are required.');
        }
        $before=$this->snapshotInfo();
        $reader=new \XMLReader();
        $previous=libxml_use_internal_errors(true);
        libxml_clear_errors();
        $count=0; $seen=[]; $rss=false; $channel=false; $language=null;
        try {
            if (!$reader->open($before['path'],null,LIBXML_NONET)) { throw new \RuntimeException('Cannot open snapshot XML.'); }
            $reader->setParserProperty(\XMLReader::LOADDTD,false);
            $reader->setParserProperty(\XMLReader::SUBST_ENTITIES,false);
            while ($reader->read()) {
                if ($reader->nodeType===\XMLReader::DOC_TYPE) { throw new \RuntimeException('DOCTYPE is not accepted.'); }
                if ($reader->nodeType!==\XMLReader::ELEMENT) { continue; }
                if ($reader->depth===0 && $reader->name==='rss') { $rss=true; }
                if ($rss && $reader->depth===1 && $reader->name==='channel') { $channel=true; }
                if ($channel && $reader->depth===2 && $reader->name==='language') {
                    if ($language!==null) { throw new \RuntimeException('Duplicate snapshot language.'); }
                    $language=strtolower(trim($reader->readString()));
                }
                if (!$channel || $reader->depth!==2 || $reader->name!=='item') { continue; }
                if (isset($this->config['snapshot_locale']) && $language!==$this->config['snapshot_locale']) {
                    throw new \RuntimeException('Snapshot language does not match the profile.');
                }
                $xml=$reader->readOuterXml();
                if (strlen($xml)>131072) { throw new \RuntimeException('Oversized product record.'); }
                $item=simplexml_load_string($xml,'SimpleXMLElement',LIBXML_NONET);
                if ($item===false) { throw new \RuntimeException('Invalid product record.'); }
                $payload=$this->item($item);
                if (isset($seen[$payload['offerId']]) || ++$count>self::MAX_PRODUCTS) {
                    throw new \RuntimeException('Duplicate product ID or snapshot product limit exceeded.');
                }
                $seen[$payload['offerId']]=true;
                $consume($payload);
            }
            if (isset($this->config['snapshot_locale']) && $language!==$this->config['snapshot_locale']) { throw new \RuntimeException('Snapshot language does not match the profile.'); }
            if (!$channel || libxml_get_errors()) { throw new \RuntimeException('Invalid or incomplete snapshot XML.'); }
            if ($before['identity']!==$this->snapshotInfo()['identity']) { throw new \RuntimeException('Snapshot changed while reading; use an atomic file replacement.'); }
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        return $count;
    }

    public function preview(): array {
        $missing=0; $sample=[];
        $count=$this->eachItem(static function(array $payload) use (&$missing,&$sample): void {
            if (count($sample)<5) { $sample[]=$payload['offerId']; }
            if (self::missingAvailabilityDate($payload)) { ++$missing; }
        });
        return ['status'=>'preview','products'=>$count,'missing_availability_date'=>$missing,'offer_ids_sample'=>$sample,'store_id'=>$this->config['store_id']];
    }

    private static function missingAvailabilityDate(array $item): bool {
        $attrs=$item['productAttributes'];
        return in_array($attrs['availability'],['PREORDER','BACKORDER'],true) && empty($attrs['availabilityDate']);
    }

    private static function writeJson(string $path,array $data): void {
        $json=json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)."\n";
        $temp=tempnam(dirname($path),'.state-');
        if ($temp===false) { throw new \RuntimeException('Cannot create Merchant state.'); }
        try {
            if (!chmod($temp,0600) || file_put_contents($temp,$json)!==strlen($json) || !rename($temp,$path)) {
                throw new \RuntimeException('Cannot save Merchant state.');
            }
        } finally { if (is_file($temp)) { unlink($temp); } }
    }

    private static function readJson(string $path): array {
        if (!is_file($path) || is_link($path) || filesize($path)>262144) { throw new \RuntimeException('Invalid Merchant state or credential file.'); }
        $data=json_decode((string)file_get_contents($path),true);
        if (!is_array($data)) { throw new \RuntimeException('Invalid Merchant JSON.'); }
        return $data;
    }

    private static function privateDirectory(string $path): void {
        if (!is_dir($path) && !mkdir($path,0700,true)) { throw new \RuntimeException('Cannot create Merchant state directory.'); }
        if (is_link($path) || (fileperms($path)&0077)!==0) { throw new \RuntimeException('Invalid Merchant state directory permissions.'); }
    }

    private function stateDirectory(): string {
        return $this->directory.'/merchant-'.$this->scope;
    }

    public function status(): array {
        $state=$this->stateDirectory().'/state.json';
        return is_file($state) ? self::readJson($state) : ['status'=>'not_started','enabled'=>$this->config['enabled']];
    }

    /** Return all unresolved absent offers, not just the preceding snapshot's warnings. */
    private static function readAbsent(string $dir,array $state): array {
        $name=$state['absent_file'] ?? '';
        if (!is_string($name) || !preg_match('/^absent-[0-9a-f]{16}\.json$/D',$name)) {
            if (empty($state['absent_from_new_snapshot'])) { return []; }
            throw new \RuntimeException('Missing unresolved offer warning file.');
        }
        $file=$dir.'/'.$name;
        if (!is_file($file) || is_link($file) || filesize($file)>3145728 || (fileperms($file)&0077)!==0) {
            throw new \RuntimeException('Invalid unresolved offer warning file.');
        }
        $ids=json_decode((string)file_get_contents($file),true);
        if (!is_array($ids) || !array_is_list($ids) || count($ids)>self::MAX_PRODUCTS) {
            throw new \RuntimeException('Invalid unresolved offer warning list.');
        }
        $result=[];
        foreach ($ids as $id) {
            if (!is_string($id) || !preg_match('/^[1-9][0-9]{0,18}$/D',$id)) { throw new \RuntimeException('Invalid unresolved offer ID.'); }
            $result[$id]=true;
        }
        return $result;
    }

    private static function saveAbsent(string $dir,array &$state,array $missing): void {
        if (count($missing)>self::MAX_PRODUCTS) {
            throw new \RuntimeException('Unresolved offer warning limit reached; review and acknowledge old IDs.');
        }
        $ids=array_map('strval',array_keys($missing));
        $name='absent-'.bin2hex(random_bytes(8)).'.json';
        self::writeJson($dir.'/'.$name,$ids);
        $state['absent_file']=$name;
        $state['absent_from_new_snapshot']=count($ids);
        $state['absent_offer_ids_sample']=array_slice($ids,0,10);
        // Keep the new warning list and its state pointer atomic as a pair.
        self::writeJson($dir.'/state.json',$state);
        foreach (glob($dir.'/absent-*.json') ?: [] as $old) { if ($old!==$dir.'/'.$name) { unlink($old); } }
    }

    private function acquireTargetLock() {
        $lockPath=$this->directory.'/target-'.$this->target.'.lock';
        if (is_link($lockPath)) { throw new \RuntimeException('Invalid Merchant target lock.'); }
        $lock=fopen($lockPath,'c');
        if ($lock===false) { throw new \RuntimeException('Cannot open Merchant target lock.'); }
        chmod($lockPath,0600);
        if (!flock($lock,LOCK_EX|LOCK_NB)) { fclose($lock); return false; }
        return $lock;
    }

    /** Local acknowledgment of one reviewed offer. Never issues a network request. */
    public function acknowledgeAbsent(string $id): array {
        if (!preg_match('/^[1-9][0-9]{0,18}$/D',$id)) { throw new \RuntimeException('Invalid offer ID.'); }
        $lock=$this->acquireTargetLock();
        if ($lock===false) { throw new \RuntimeException('Merchant sync is running; retry acknowledgment later.'); }
        try {
            $dir=$this->stateDirectory();
            $state=self::readJson($dir.'/state.json');
            $missing=self::readAbsent($dir,$state);
            if (!isset($missing[$id])) { throw new \RuntimeException('Offer ID is not in the unresolved warning list.'); }
            unset($missing[$id]);
            self::saveAbsent($dir,$state,$missing);
            return ['status'=>'acknowledged','offer_id'=>$id,'absent_from_new_snapshot'=>$state['absent_from_new_snapshot']];
        } finally { fclose($lock); }
    }

    private function prepare(string $dir,array $info,int $now,?array $previous): array {
        // Queue creation completes before any network calls. Bad XML cannot produce a partial upload.
        $name='queue-'.bin2hex(random_bytes(8)).'.jsonl';
        $path=$dir.'/'.$name;
        $temp=tempnam($dir,'.queue-');
        if ($temp===false) { throw new \RuntimeException('Cannot create queue.'); }
        $handle=fopen($temp,'wb');
        if ($handle===false) { unlink($temp); throw new \RuntimeException('Cannot open queue.'); }
        try {
            $present=[];
            $count=$this->eachItem(static function(array $payload) use($handle,&$present): void {
                $present[$payload['offerId']]=true;
                $line=json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)."\n";
                if (fwrite($handle,$line)!==strlen($line)) { throw new \RuntimeException('Cannot write queue.'); }
            });
            if ($count===0 || $info['identity']!==$this->snapshotInfo()['identity']) {
                throw new \RuntimeException('Empty or changed snapshot; refusing replacement.');
            }
            if (!fflush($handle)) { throw new \RuntimeException('Cannot flush queue.'); }
            fclose($handle); $handle=null;
            if (!chmod($temp,0600) || !rename($temp,$path)) { throw new \RuntimeException('Cannot publish queue.'); }
            $state=['queue'=>$name,'source_identity'=>$info['identity'],'snapshot_time'=>$info['mtime'],'created_at'=>$now,'offset'=>0,'processed'=>0,'products'=>$count,'sent_total'=>0,'rejected_total'=>0,'attempts'=>0,'retry_at'=>0,'status'=>'ready'];
            // Carry forward unresolved offers until they reappear or are explicitly acknowledged.
            // Report absent entries only; never delete a listing in Merchant Center.
            $missing=$previous===null ? [] : self::readAbsent($dir,$previous);
            $missing=array_diff_key($missing,$present);
            if ($previous!==null && preg_match('/^queue-[0-9a-f]{16}\.jsonl$/D',(string)$previous['queue'])) {
                $prior=fopen($dir.'/'.$previous['queue'],'rb');
                if ($prior===false) { throw new \RuntimeException('Cannot compare previous Merchant queue.'); }
                try {
                    while (($line=fgets($prior,262145))!==false) {
                        $item=json_decode($line,true);
                        if (!is_array($item) || !isset($item['offerId'])) { throw new \RuntimeException('Invalid prior Merchant item.'); }
                        if (!isset($present[$item['offerId']])) {
                            $missing[$item['offerId']]=true;
                            if (count($missing)>self::MAX_PRODUCTS) { throw new \RuntimeException('Unresolved offer warning limit reached; review and acknowledge old IDs.'); }
                        }
                    }
                } finally { fclose($prior); }
            }
            self::saveAbsent($dir,$state,$missing);
            // Remove completed or abandoned queue files only after durable new state.
            foreach (glob($dir.'/queue-*.jsonl') ?: [] as $old) { if ($old!==$path) { unlink($old); } }
            return $state;
        } finally {
            if (is_resource($handle)) { fclose($handle); }
            if (is_file($temp)) { unlink($temp); }
        }
    }

    private function remembered(string $dir,string $id): string {
        $hash=hash('sha256',$id);
        $shard=$dir.'/sent/'.substr($hash,0,2);
        self::privateDirectory($shard);
        return $shard.'/'.$hash.'.json';
    }

    private static function b64url(string $bytes): string {
        return rtrim(strtr(base64_encode($bytes),'+/','-_'),'=');
    }

    private function accessToken(): string {
        if ($this->token!==null) { return $this->token; }
        $credentials=self::readJson($this->privateFile($this->config['service_account'],65536));
        $email=$credentials['client_email'] ?? '';
        $key=$credentials['private_key'] ?? '';
        if (($credentials['type'] ?? '')!=='service_account' || !is_string($email) || !filter_var($email,FILTER_VALIDATE_EMAIL)
            || !is_string($key) || !function_exists('openssl_sign')) {
            throw new \RuntimeException('Invalid service account key or missing OpenSSL.');
        }
        $now=time();
        $assertion=self::b64url('{"alg":"RS256","typ":"JWT"}').'.'.self::b64url(json_encode([
            'iss'=>$email,'scope'=>'https://www.googleapis.com/auth/content','aud'=>'https://oauth2.googleapis.com/token','iat'=>$now,'exp'=>$now+3600
        ],JSON_THROW_ON_ERROR));
        if (!openssl_sign($assertion,$signature,$key,OPENSSL_ALGO_SHA256)) { throw new \RuntimeException('Cannot sign service account assertion.'); }
        $assertion.='.'.self::b64url($signature);
        $reply=$this->request('POST','https://oauth2.googleapis.com/token',['Content-Type: application/x-www-form-urlencoded'],http_build_query([
            'grant_type'=>'urn:ietf:params:oauth:grant-type:jwt-bearer','assertion'=>$assertion
        ],'','&',PHP_QUERY_RFC3986));
        if ($reply['status']!==200) { throw new MerchantApiRetry('OAuth request rejected.', $reply['status'],$reply['retry_after']); }
        $json=json_decode($reply['body'],true);
        $token=$json['access_token'] ?? null;
        if (!is_string($token) || $token==='' || strlen($token)>4096 || preg_match('/[\x00-\x20\x7f]/',$token)) {
            throw new \RuntimeException('Invalid OAuth response.');
        }
        $this->token=$token;
        return $token;
    }

    private function request(string $method,string $url,array $headers,string $body): array {
        try {
            $reply=($this->transport)($method,$url,$headers,$body);
        } catch (\Throwable $e) {
            // HTTP response bodies and provider exceptions may contain credentials.
            throw new MerchantApiRetry('Merchant HTTPS transport failed.',0,0);
        }
        if (!is_array($reply) || !isset($reply['status'],$reply['body'],$reply['retry_after']) ||
            !is_int($reply['status']) || !is_string($reply['body']) || !is_int($reply['retry_after'])) {
            throw new MerchantApiRetry('Invalid Merchant HTTPS result.',0,0);
        }
        return $reply;
    }

    private function sourceName(): string {
        return 'accounts/'.$this->config['account_id'].'/dataSources/'.$this->config['data_source_id'];
    }

    private function verifySource(): void {
        if ($this->sourceChecked) { return; }
        $reply=$this->request('GET','https://merchantapi.googleapis.com/datasources/v1/'.$this->sourceName(),['Authorization: Bearer '.$this->accessToken()],'');
        if ($reply['status']!==200) { throw new MerchantApiRetry('Cannot verify Merchant data source.',$reply['status'],$reply['retry_after']); }
        $data=json_decode($reply['body'],true);
        $primary=$data['primaryProductDataSource'] ?? null;
        if (($data['name'] ?? '')!==$this->sourceName() || ($data['input'] ?? '')!=='API' || !is_array($primary) ||
            !empty($primary['legacyLocal']) || ($primary['feedLabel'] ?? '')!==$this->config['feed_label']
            || ($primary['contentLanguage'] ?? '')!==$this->config['content_language']) {
            throw new \RuntimeException('Use a dedicated online primary API source with matching language and feed label.');
        }
        $this->sourceChecked=true;
    }

    private function verifyMigrationSource(): void {
        if ($this->migrationSourceChecked) { return; }
        $old=$this->config['migration_source_id'] ?? '';
        if ($old==='') { throw new \RuntimeException('No migration source specified.'); }
        $name='accounts/'.$this->config['account_id'].'/dataSources/'.$old;
        $reply=$this->request('GET','https://merchantapi.googleapis.com/datasources/v1/'.$name,
            ['Authorization: Bearer '.$this->accessToken()],'');
        if ($reply['status']!==200) { throw new MerchantApiRetry('Cannot verify original XML data source.',$reply['status'],$reply['retry_after']); }
        $data=json_decode($reply['body'],true);
        $primary=$data['primaryProductDataSource'] ?? null;
        if (($data['name'] ?? '')!==$name || ($data['input'] ?? '')!=='FILE' || !is_array($primary) ||
            !empty($primary['legacyLocal']) || ($primary['feedLabel'] ?? '')!==$this->config['feed_label'] ||
            ($primary['contentLanguage'] ?? '')!==$this->config['content_language']) {
            throw new \RuntimeException('The old source must be a primary online FILE source with exactly the same language and feed label.');
        }
        $this->migrationSourceChecked=true;
    }

    public function checkConnection(): array {
        $this->token=null;
        $this->sourceChecked=false;
        $this->migrationSourceChecked=false;
        $this->verifySource();
        if (!empty($this->config['migration_source_id'])) { $this->verifyMigrationSource(); }
        return ['status'=>'source_verified'];
    }

    private function publish(array $item): int {
        // Google requires a real dispatch date for preorders/backorders.
        // 422 here is a local validation outcome, not a Google HTTP reply.
        if (self::missingAvailabilityDate($item)) { return 422; }
        $this->verifySource();
        // Insert can move offers between data sources. Check processed ownership first.
        $productId=self::b64url($item['contentLanguage'].'~'.$item['feedLabel'].'~'.$item['offerId']);
        $existing=$this->request('GET','https://merchantapi.googleapis.com/products/v1/accounts/'.$this->config['account_id'].'/products/'.$productId,
            ['Authorization: Bearer '.$this->accessToken()],'');
        if ($existing['status']===200) {
            $data=json_decode($existing['body'],true);
            $source=$data['dataSource'] ?? '';
            if ($source!==$this->sourceName()) {
                $old=$this->config['migration_source_id'] ?? '';
                if ($old==='' || empty($this->config['migration_confirmed']) || $source!=='accounts/'.$this->config['account_id'].'/dataSources/'.$old) {
                    return 409;
                }
                $this->verifyMigrationSource();
            }
            foreach (['offerId','contentLanguage','feedLabel'] as $field) {
                if (($data[$field] ?? null)!==$item[$field]) { throw new MerchantApiRetry('Unconfirmed product lookup response.',0,0); }
            }
        } elseif ($existing['status']!==404) {
            throw new MerchantApiRetry('Merchant product ownership check failed.',$existing['status'],$existing['retry_after']);
        }
        $reply=$this->request('POST','https://merchantapi.googleapis.com/products/v1/accounts/'.$this->config['account_id'].'/productInputs:insert?dataSource='.rawurlencode($this->sourceName()),
            ['Content-Type: application/json','Authorization: Bearer '.$this->accessToken()],
            json_encode($item,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
        if ($reply['status']===400) { return 400; } // Invalid product; do not obstruct subsequent valid products.
        if ($reply['status']!==200) { throw new MerchantApiRetry('Merchant product input request failed.',$reply['status'],$reply['retry_after']); }
        $data=json_decode($reply['body'],true);
        foreach (['offerId','contentLanguage','feedLabel'] as $field) {
            if (($data[$field] ?? null)!==$item[$field]) { throw new MerchantApiRetry('Unconfirmed product input response.',0,0); }
        }
        return 200;
    }

    public function run(int $now,bool $preferCurrentSnapshot=false): array {
        if (!$this->config['enabled']) { return ['status'=>'disabled','sent'=>0]; }
        // Serialize by Merchant product identity even when a different local store uses the same account/label.
        $lock=$this->acquireTargetLock();
        if ($lock===false) { return ['status'=>'busy','sent'=>0]; }
        try {
            $binding=$this->directory.'/target-'.$this->target.'.json';
            if (is_file($binding)) {
                if ((self::readJson($binding)['scope'] ?? '')!==$this->scope) { throw new \RuntimeException('Merchant target already bound to another store/source/currency.'); }
            } else {
                self::writeJson($binding,['scope'=>$this->scope]);
            }
            $dir=$this->stateDirectory();
            self::privateDirectory($dir);
            $stateFile=$dir.'/state.json';
            $state=is_file($stateFile)?self::readJson($stateFile):null;
            if ($state!==null && $state['retry_at']>$now) {
                return ['status'=>'retry_wait','sent'=>0,'retry_at'=>$state['retry_at']];
            }
            $info=$this->snapshotInfo();
            if ($info['mtime']>$now+300 || $now-$info['mtime']>$this->config['max_snapshot_age_seconds']) {
                throw new \RuntimeException('Snapshot is stale; export a fresh native Merchant XML feed.');
            }
            // Standalone CLI completes a stable queue; managed profiles use the current scheduled snapshot.
            if ($state===null || $now-$state['snapshot_time']>$this->config['max_snapshot_age_seconds']
                || (($preferCurrentSnapshot || $state['processed']===$state['products']) && $state['source_identity']!==$info['identity'])) {
                $state=$this->prepare($dir,$info,$now,$state);
            }
            if ($state['processed']===$state['products']) {
                return ['status'=>'complete','sent'=>0,'rejected_total'=>$state['rejected_total'],'absent_from_new_snapshot'=>$state['absent_from_new_snapshot']];
            }
            return $this->batch($dir,$state,$now);
        } finally { fclose($lock); }
    }

    private function batch(string $dir,array $state,int $now): array {
        if (!preg_match('/^queue-[0-9a-f]{16}\.jsonl$/D',(string)$state['queue'])) { throw new \RuntimeException('Invalid Merchant queue identity.'); }
        $path=$dir.'/'.$state['queue'];
        if (!is_file($path) || is_link($path)) { throw new \RuntimeException('Missing Merchant queue.'); }
        $handle=fopen($path,'rb');
        if ($handle===false) { throw new \RuntimeException('Cannot open Merchant queue.'); }
        if (!is_int($state['offset']) || $state['offset']<0 || fseek($handle,$state['offset'])!==0) {
            fclose($handle); throw new \RuntimeException('Cannot resume Merchant queue.');
        }
        $sent=0; $attempted=0; $visited=0;
        $limit=$this->config['batch_size'];
        // A no-change run skips up to 1000 records without API traffic. Limit network attempts and wall time.
        $started=microtime(true);
        $this->token=null; $this->sourceChecked=false; $this->migrationSourceChecked=false;
        try {
            while ($state['processed']<$state['products'] && $attempted<$limit && $visited<1000 && microtime(true)-$started<45) {
                ++$visited;
                $line=fgets($handle,262145);
                if ($line===false || !str_ends_with($line,"\n")) { throw new \RuntimeException('Incomplete Merchant queue record.'); }
                $item=json_decode($line,true);
                if (!is_array($item) || !isset($item['offerId']) || !is_string($item['offerId']) ||
                    ($item['feedLabel'] ?? '')!==$this->config['feed_label'] ||
                    ($item['contentLanguage'] ?? '')!==$this->config['content_language']) { throw new \RuntimeException('Invalid Merchant queue record.'); }
                $hash=hash('sha256',$line);
                $record=$this->remembered($dir,$item['offerId']);
                $previous=is_file($record)?self::readJson($record):[];
                $same=($previous['hash'] ?? '')===$hash;
                $updatedRecently=$same && ($previous['accepted_at'] ?? 0)>0 && $now-$previous['accepted_at']<self::REFRESH_SECONDS;
                $rejectedRecently=$same && ($previous['rejected_at'] ?? 0)>0 && $now-$previous['rejected_at']<86400
                    && ($previous['migration_source_id'] ?? '')===($this->config['migration_source_id'] ?? '');
                $skip=$updatedRecently || $rejectedRecently;
                if ($rejectedRecently) {
                    ++$state['rejected_total'];
                    $state['last_rejected_offer_id']=$item['offerId'];
                    $state['last_rejected_http_status']=$previous['http_status'];
                }
                if (!$skip) {
                    ++$attempted;
                    try {
                        $result=$this->publish($item);
                    } catch (MerchantApiRetry $e) {
                        ++$state['attempts'];
                        $delay=max(60,min(86400,max($e->retryAfter,60*2**min(10,$state['attempts']-1))));
                        $state['retry_at']=$now+$delay;
                        $state['status']='retry';
                        $state['last_http_status']=$e->httpStatus;
                        self::writeJson($dir.'/state.json',$state);
                        return ['status'=>'retry','sent'=>$sent,'retry_at'=>$state['retry_at'],'http_status'=>$e->httpStatus];
                    }
                    if ($result===200) {
                        self::writeJson($record,['hash'=>$hash,'accepted_at'=>$now]);
                        ++$sent; ++$state['sent_total'];
                    } else {
                        self::writeJson($record,['hash'=>$hash,'rejected_at'=>$now,'http_status'=>$result,'migration_source_id'=>$this->config['migration_source_id'] ?? '']);
                        ++$state['rejected_total'];
                        $state['last_rejected_offer_id']=$item['offerId'];
                        $state['last_rejected_http_status']=$result;
                    }
                }
                ++$state['processed'];
                $state['offset']=ftell($handle);
                $state['attempts']=0;
                $state['retry_at']=0;
                $state['status']=$state['processed']===$state['products']?'complete':'ready';
                if (!$skip || $visited%100===0 || $state['status']==='complete') {
                    self::writeJson($dir.'/state.json',$state);
                }
            }
            self::writeJson($dir.'/state.json',$state);
        } finally { fclose($handle); }
        return ['status'=>$state['status'],'sent'=>$sent,'processed'=>$state['processed'],'products'=>$state['products'],'rejected_total'=>$state['rejected_total'],'absent_from_new_snapshot'=>$state['absent_from_new_snapshot']];
    }

    private static function http(string $method,string $url,array $headers,string $body): array {
        if (!extension_loaded('curl')) { throw new \RuntimeException('PHP cURL is required.'); }
        // Only fixed Google service endpoints are accepted; no arbitrary URLs or redirects.
        if (!preg_match('~^https://(?:oauth2\.googleapis\.com/token|merchantapi\.googleapis\.com/(?:products/v1/accounts/[0-9]+/productInputs:insert\?dataSource=accounts%2F[0-9]+%2FdataSources%2F[0-9]+|datasources/v1/accounts/[0-9]+/dataSources/[0-9]+|products/v1/accounts/[0-9]+/products/[A-Za-z0-9_-]+))$~D',$url)) {
            throw new \RuntimeException('Invalid Google endpoint.');
        }
        $curl=curl_init($url);
        if ($curl===false) { throw new \RuntimeException('Cannot initialize HTTPS.'); }
        $reply=''; $retry=0;
        $options=[
            CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>10,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
            CURLOPT_NOSIGNAL=>true,
            CURLOPT_WRITEFUNCTION=>static function($ch,string $chunk) use(&$reply): int {
                if (strlen($reply)+strlen($chunk)>1048576) { return 0; }
                $reply.=$chunk; return strlen($chunk);
            },
            CURLOPT_HEADERFUNCTION=>static function($ch,string $line) use(&$retry): int {
                if (stripos($line,'Retry-After:')===0) {
                    $value=trim(substr($line,12));
                    $retry=ctype_digit($value)?(int)$value:max(0,(int)strtotime($value)-time());
                    $retry=max(0,min(86400,$retry));
                }
                return strlen($line);
            }
        ];
        if ($method==='POST') { $options[CURLOPT_POSTFIELDS]=$body; }
        try {
            if (!curl_setopt_array($curl,$options) || curl_exec($curl)===false) { throw new \RuntimeException('Google HTTPS request failed.'); }
            return ['status'=>(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE),'body'=>$reply,'retry_after'=>$retry];
        } finally { unset($curl); }
    }
}

final class MerchantApiRetry extends \RuntimeException {
    public function __construct(string $message,public readonly int $httpStatus,public readonly int $retryAfter) {
        parent::__construct($message);
    }
}

