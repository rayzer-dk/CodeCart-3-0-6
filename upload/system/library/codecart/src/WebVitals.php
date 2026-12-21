<?php
namespace CodeCart\Core;

/** Opt-in, bounded, first-party field data. Never retain identifiers, raw URLs or query values. */
final class WebVitals {
    const DAYS = 28;
    const SAMPLE_RATE = 10;
    const DAILY_CAP = 2000;
    const PREFIX = 'analytics_codecart_vitals';
    const SCOPES = ['home','product','listing','content'];
    const METRICS = ['LCP','INP','CLS'];
    private const BINS = [
        'LCP'=>[500,1000,1500,2000,2500,3000,3500,4000,5000,7500,10000,15000,30000,60000],
        'INP'=>[50,100,150,200,250,300,400,500,750,1000,2000,4000,10000,60000],
        'CLS'=>[0.025,0.05,0.075,0.1,0.15,0.2,0.25,0.35,0.5,0.75,1,2,5,10]
    ];
    const CRAWL_KEYS = ['requests','filtered','allowlisted','noindex','legacy','presentation','multi_filter','noncanonical','invalid_filter','pagination'];
    private $directory;
    private $store;

    public function __construct(string $directory, int $store) {
        $this->directory = rtrim($directory, '/\\') . DIRECTORY_SEPARATOR;
        $this->store = max(0, $store);
    }

    /** Settings inherited from the main store must never enable another store. */
    public static function enabled($config, string $kind): bool {
        return in_array($kind, ['rum','crawl'], true)
            && (int)$config->get(self::PREFIX.'_status') === 1
            && $config->get(self::PREFIX.'_scope') !== null
            && (int)$config->get(self::PREFIX.'_scope') === (int)$config->get('config_store_id')
            && (int)$config->get(self::PREFIX.'_'.$kind) === 1;
    }

    public static function pageScope(array $query): string {
        $route = $query['route'] ?? 'common/home';
        if (!is_string($route)) { return ''; }
        if ($route === 'common/home') { return 'home'; }
        if ($route === 'product/product') { return 'product'; }
        if (in_array($route, ['product/category','product/manufacturer','product/manufacturer/info','product/special'], true)) { return 'listing'; }
        if (in_array($route, ['information/information','blog/article','blog/category','blog/latest','information/uni_news_story','information/uni_news'], true)) { return 'content'; }
        return '';
    }

    public static function acceptedPayload(string $body): array {
        if ($body === '' || strlen($body) > 512) { return []; }
        $decoded = json_decode($body, true, 4);
        if (!is_array($decoded) || array_diff(array_keys($decoded), ['scope','metrics']) ||
            !is_string($decoded['scope'] ?? null) || !in_array($decoded['scope'], self::SCOPES, true) ||
            !is_array($decoded['metrics'] ?? null) || !$decoded['metrics'] || array_diff(array_keys($decoded['metrics']), self::METRICS)) { return []; }
        $metrics = [];
        foreach ($decoded['metrics'] as $name=>$value) {
            if ((!is_int($value) && !is_float($value)) || !is_finite((float)$value) || $value < 0 ||
                ($name === 'CLS' ? $value > 100 : $value > 3600000)) { return []; }
            $metrics[$name] = (float)$value;
        }
        return ['scope'=>$decoded['scope'],'metrics'=>$metrics];
    }

    private static function origin(string $url): string {
        $parts = parse_url($url);
        if (!is_array($parts) || !isset($parts['scheme'],$parts['host']) ||
            !in_array(strtolower($parts['scheme']), ['http','https'], true) || isset($parts['user']) || isset($parts['pass'])) { return ''; }
        $scheme = strtolower($parts['scheme']);
        return $scheme.'://'.strtolower($parts['host']).':'.($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
    }

    public static function acceptedRequest(array $server, string $base): bool {
        $origin = self::origin($base);
        return ($server['REQUEST_METHOD'] ?? '') === 'POST'
            && strtolower(trim(explode(';',(string)($server['CONTENT_TYPE'] ?? ''),2)[0])) === 'application/json'
            && $origin !== '' && $origin === self::origin((string)($server['HTTP_ORIGIN'] ?? ''))
            && in_array((string)($server['HTTP_SEC_FETCH_SITE'] ?? ''), ['', 'same-origin'], true)
            && (int)($server['CONTENT_LENGTH'] ?? 0) <= 512;
    }

    public static function declaredCrawler(array $server): bool {
        return ($server['REQUEST_METHOD'] ?? '') === 'GET'
            && preg_match('/bot|crawl|spider|slurp|bingpreview/i',(string)($server['HTTP_USER_AGENT'] ?? '')) === 1;
    }

    /** Counts only resolved native category pages; no stored category IDs or filter values. */
    public static function crawlFlags(array $query, $policy): array {
        if (($query['route'] ?? '') !== 'product/category') { return []; }
        $path = $query['path'] ?? '';
        if (!is_string($path) && !is_int($path)) { return []; }
        if (!preg_match('/^[1-9][0-9]*(?:_[1-9][0-9]*)*$/D',(string)$path) || strlen((string)$path)>100) { return []; }
        $parts=explode('_',(string)$path);
        $category=(int)end($parts);
        $flags=['requests'=>1];
        if (isset($query['sort']) || isset($query['order']) || isset($query['limit'])) { $flags['presentation']=1; }
        if (isset($query['page']) && is_scalar($query['page']) && (int)$query['page']>1) { $flags['pagination']=1; }
        if (isset($query['filter']) && $query['filter']!=='') {
            $flags['filtered']=1;
            if (!is_string($query['filter']) || strlen($query['filter'])>1024 || !preg_match('/^[0-9]+(?:,[0-9]+)*$/D',$query['filter'])) {
                $flags['invalid_filter']=1;
                return $flags;
            }
            $normalized=$policy->normalizeFilter($query['filter']);
            if ($normalized==='') { $flags['invalid_filter']=1; return $flags; }
            if ($normalized!==$query['filter']) { $flags['noncanonical']=1; }
            if (strpos($normalized,',')!==false) { $flags['multi_filter']=1; }
        }
        // Native SEO policy applies to presentation variants even without filter IDs.
        $decision=$policy->category($category,$query);
        if (empty($decision['managed'])) { $flags['legacy']=1; }
        else {
            if (!empty($decision['filter_indexable'])) { $flags['allowlisted']=1; }
            if (!empty($decision['noindex'])) { $flags['noindex']=1; }
        }
        return $flags;
    }

    private function path(int $day): string { return $this->directory . 'store-' . $this->store . '-slot-' . ($day % self::DAYS) . '.json'; }

    private function getDay(int $day): array {
        $path = $this->path($day);
        if (!is_file($path)) { return []; }
        $raw = @file_get_contents($path, false, null, 0, 65536);
        if (!is_string($raw)) { return []; }
        $data = json_decode($raw,true,8);
        return is_array($data) && ($data['day'] ?? null) === $day ? $data : [];
    }

    private static function counts($raw, int $length): array {
        $result=array_fill(0,$length,0);
        if (!is_array($raw)) { return $result; }
        for ($i=0;$i<$length;$i++) { $result[$i]=max(0,min(self::DAILY_CAP,(int)($raw[$i]??0))); }
        return $result;
    }

    private function record(string $kind,array $item,int $day): bool {
        if (!$item || !in_array($kind,['rum','crawl'],true) || $day<0) { return false; }
        if (!is_dir($this->directory) && !@mkdir($this->directory,0700,true) && !is_dir($this->directory)) { return false; }
        $path=$this->path($day);
        // Keep the lock in a fixed separate file; atomic rename never releases its lock.
        $lock=@fopen($path.'.lock','c+b');
        if (!$lock) { return false; }
        try {
            if (!flock($lock,LOCK_EX|LOCK_NB)) { return false; }
            $data=$this->getDay($day);
            if (!$data) { $data=['day'=>$day,'rum_count'=>0,'crawl_count'=>0,'rum'=>[],'crawl'=>[]]; }
            $key=$kind.'_count';
            $count=max(0,(int)($data[$key]??0));
            if ($count>=self::DAILY_CAP) { return false; }
            if ($kind==='rum') {
                foreach ($item['metrics'] as $name=>$value) {
                    $bounds=self::BINS[$name];
                    $bucket=0;
                    while (isset($bounds[$bucket]) && $value>$bounds[$bucket]) { ++$bucket; }
                    $hist=self::counts($data['rum'][$item['scope']][$name]??null,count($bounds)+1);
                    $hist[$bucket]++;
                    $data['rum'][$item['scope']][$name]=$hist;
                }
            } else {
                foreach (self::CRAWL_KEYS as $flag) {
                    if (!empty($item[$flag])) { $data['crawl'][$flag]=max(0,min(self::DAILY_CAP,(int)($data['crawl'][$flag]??0)))+1; }
                }
            }
            $data[$key]=$count+1;
            $encoded=json_encode($data,JSON_THROW_ON_ERROR);
            $temp=tempnam($this->directory,'.vitals-');
            if ($temp===false) { return false; }
            try {
                if (file_put_contents($temp,$encoded)!==strlen($encoded)) { return false; }
                @chmod($temp,0600);
                return @rename($temp,$path);
            } finally { if (is_file($temp)) { @unlink($temp); } }
        } finally { flock($lock,LOCK_UN); fclose($lock); }
    }

    public function recordRum(array $item, ?int $day=null): bool {
        // Public API must validate even when not called through the collector.
        $raw=json_encode($item);
        if (!is_string($raw)) { return false; }
        return $this->record('rum', self::acceptedPayload($raw), $day??intdiv(time(),86400));
    }

    public function recordCrawl(array $flags, ?int $day=null): bool {
        if (($flags['requests']??null)!==1 || array_diff(array_keys($flags),self::CRAWL_KEYS)) { return false; }
        return $this->record('crawl',$flags,$day??intdiv(time(),86400));
    }

    /** Histogram p75 upper bound; never fabricate a value for unsupported/missing metrics. */
    public static function p75(string $metric,array $counts): array {
        if (!isset(self::BINS[$metric])) { return ['count'=>0,'upper'=>null,'overflow'=>false]; }
        $bounds=self::BINS[$metric];
        $total=array_sum($counts);
        if ($total<=0) { return ['count'=>0,'upper'=>null,'overflow'=>false]; }
        $rank=(int)ceil($total*.75);
        $running=0;
        foreach ($bounds as $index=>$bound) {
            $running+=(int)($counts[$index]??0);
            if ($running>=$rank) { return ['count'=>$total,'upper'=>$bound,'overflow'=>false]; }
        }
        return ['count'=>$total,'upper'=>end($bounds),'overflow'=>true];
    }

    public function report(?int $day=null): array {
        $day=$day??intdiv(time(),86400);
        $hist=[];$crawl=array_fill_keys(self::CRAWL_KEYS,0);
        foreach (array_merge(['all'],self::SCOPES) as $scope) {
            foreach (self::METRICS as $metric) { $hist[$scope][$metric]=array_fill(0,count(self::BINS[$metric])+1,0); }
        }
        for ($d=max(0,$day-self::DAYS+1);$d<=$day;$d++) {
            $data=$this->getDay($d);
            foreach (self::SCOPES as $scope) {
                foreach (self::METRICS as $metric) {
                    $counts=self::counts($data['rum'][$scope][$metric]??null,count(self::BINS[$metric])+1);
                    foreach ($counts as $i=>$count) { $hist[$scope][$metric][$i]+=$count; $hist['all'][$metric][$i]+=$count; }
                }
            }
            foreach (self::CRAWL_KEYS as $key) { $crawl[$key]+=max(0,min(self::DAILY_CAP,(int)($data['crawl'][$key]??0))); }
        }
        $rows=[];
        foreach ($hist as $scope=>$metrics) {
            foreach ($metrics as $metric=>$counts) { $rows[$scope][$metric]=self::p75($metric,$counts); }
        }
        return ['vitals'=>$rows,'crawl'=>$crawl];
    }
}
