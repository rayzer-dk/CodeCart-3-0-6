<?php
declare(strict_types=1);

namespace CodeCart\Integration;

/**
 * BlackBox transport, isolated from checkout and admin templates.
 * Protocol source: the supplied OpenCart 3.x BlackBox integration.
 * Never log the request URL, key, phone or raw response.
 */
final class BlackBoxClient {
    public const RESULT_FORMAT = 4;
    private const LOOKUP = 'https://blackbox.net.ua/api';
    private const REPORT = 'https://blackbox.net.ua/api_v2';

    public function __construct(private string $key, private ?\Closure $transport = null) {}

    /** Only Ukrainian phone numbers are supported by this integration. */
    public static function normalize(string $phone): ?string {
        if (!preg_match('/^[+0-9\s().-]+$/D', $phone)) {
            return null;
        }
        $digits = preg_replace('/\D/', '', $phone);
        $international = str_starts_with(ltrim($phone), '+');
        if ($international && !(strlen($digits) === 12 && str_starts_with($digits, '380'))) {
            return null;
        }
        if (strlen($digits) === 12 && str_starts_with($digits, '380')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 14 && str_starts_with($digits, '00380')) {
            $digits = substr($digits, 4);
        }
        // Do not reinterpret a foreign international number as a Ukrainian local number.
        if (str_starts_with($digits, '00')) {
            return null;
        }
        return preg_match('/^0[0-9]{9}$/D', $digits) ? $digits : null;
    }

    /** Documented envelope; data contents are not specified by the provider. */
    public static function interpret(array $response, ?string $expectedPhone = null): array {
        $meta = ['format' => self::RESULT_FORMAT];
        $quota = self::number($response['count_query'] ?? null);
        if ($quota !== null) { $meta['quota'] = $quota; }
        if (!empty($response['error']) || !in_array($response['success'] ?? null, [true, 1, '1'], true)) {
            $error = (array)($response['error'] ?? []);
            $code = self::number($error['code'] ?? null);
            $reason = match ($code) { 101 => 'params', 102 => 'auth', 103 => 'missing', 104 => 'limit', 105 => 'server', default => 'api' };
            if ($code !== null) { $meta['api_code'] = $code; }
            return ['state'=>'error','count'=>null,'reason'=>$reason] + $meta;
        }
        if (array_key_exists('request_id', $response) && self::number($response['request_id']) !== 10000) {
            return ['state'=>'error','count'=>null,'reason'=>'schema','schema'=>'request_id: unexpected'] + $meta;
        }
        $data = $response['data'] ?? null;
        $meta['schema'] = (array_key_exists('data', $response) ? 'data: ' . self::shape($data) : 'data: missing')
            . '; request_id: ' . (self::number($response['request_id'] ?? null) === 10000 ? 'matched' : 'missing or unexpected')
            . '; count_query: ' . ($quota !== null ? 'present' : 'missing or invalid');
        // The supplied vendor module uses isset(data) as its match condition.
        // Accept its absent/null no-match case only for a complete, matching success envelope.
        if ($data === [] || ($data === null && $quota !== null && self::number($response['request_id'] ?? null) === 10000)) {
            return ['state'=>'clean','count'=>0] + $meta;
        }
        // A provider may return its human-readable search summary instead of structured records.
        // Extract only an explicit, recognized count phrase. Never expose the raw response or HTML.
        if (is_string($data)) {
            $summary = self::summaryCount($data);
            if ($summary !== null) { return ['state'=>$summary === 0 ? 'clean' : 'match','count'=>$summary] + $meta; }
        }
        if (!is_array($data) && !is_object($data)) { return ['state'=>'unknown','count'=>null] + $meta; }
        $obj = (array)$data;
        if (!$obj) { return ['state'=>'unknown','count'=>null] + $meta; }
        // Observed v1 response: data is keyed by a dynamic identifier and each buyer
        // contains phone, phone_formatted, fios and tracks[]. Track IDs identify records,
        // not complaint totals. Process this shape before speculative legacy summaries.
        $tracks = self::buyerTracks($obj, $expectedPhone);
        if ($tracks !== null) {
            $meta['schema'] .= '; complaint count source: buyer.tracks';
            return $tracks + $meta;
        }
        $summary = self::findSummary($data);
        $count = $summary['count'];
        if ($summary['conflict']) { $meta['schema'] .= '; complaint count: conflicting candidates'; }
        elseif ($summary['source'] !== null) { $meta['schema'] .= '; complaint count source: ' . $summary['source']; }
        $list = is_array($data) && array_is_list($data) ? $data : null;
        $explicitList = false;
        foreach (['complaints','reports','records','reviews'] as $key) {
            if (isset($obj[$key]) && is_array($obj[$key]) && array_is_list($obj[$key])) { $list=$obj[$key]; $explicitList=in_array($key,['complaints','reports'],true); break; }
        }
        if (!$explicitList) {
            $nested = self::findComplaintList($data);
            if ($nested !== null) { $list = $nested; $explicitList = true; }
        }
        if ($list === null && self::record($obj)) { $list=[$obj]; }
        $details=[]; $seen=[]; $valid=0; $allValid=true;
        foreach ($list ?? [] as $entry) {
            if (!is_array($entry) && !is_object($entry)) { $allValid=false; continue; }
            $record=self::record((array)$entry);
            if (!$record) { $allValid=false; continue; }
            $identity=$record['ttn'] ?? null;
            if ($identity !== null && isset($seen[$identity])) { continue; }
            if ($identity !== null) { $seen[$identity]=true; }
            $valid++;
            // Store only allowlisted display fields, not names, phones or waybills.
            unset($record['ttn']);
            if ($record && count($details)<20) { $details[]=$record; }
        }
        // Count only identifiable distinct waybills, or an explicit complaint count.
        if (!$summary['conflict'] && $count === null && $list !== null && $list && $allValid && count($seen)===$valid && $valid>0) { $count=$valid; }
        if (!$summary['conflict'] && $count === null && $explicitList && $allValid && $valid>0) { $count=$valid; }
        if ($count === 0 && $valid>0) { $count=null; }
        if (!$summary['conflict'] && ($count === 0 || ($explicitList && $list === [] && $count === null)) && $valid===0 && ($list===[] || $list===null)) { return ['state'=>'clean','count'=>0] + $meta; }
        // A nonempty undocumented container is only a provider record, not proof of complaints.
        return ['state'=>'match','count'=>$count,'details'=>$details] + $meta;
    }

    /** Parse the buyer/track shape observed in a real API response diagnostic. */
    private static function buyerTracks(array $data, ?string $expectedPhone): ?array {
        $buyers = array_key_exists('tracks', $data) ? [$data] : $data;
        $found = false; $complete = true; $matched = false;
        $seen = []; $details = [];
        foreach ($buyers as $buyer) {
            if (!is_array($buyer) && !is_object($buyer)) { continue; }
            $buyer = (array)$buyer;
            if (!array_key_exists('tracks', $buyer) || (!array_key_exists('phone', $buyer) && !array_key_exists('phone_formatted', $buyer))) { continue; }
            $found = true;
            $phone = self::normalize(is_string($buyer['phone'] ?? null) ? $buyer['phone'] : '');
            $phone ??= self::normalize(is_string($buyer['phone_formatted'] ?? null) ? $buyer['phone_formatted'] : '');
            if ($expectedPhone !== null && $phone !== $expectedPhone) { $complete = false; continue; }
            $matched = true;
            $tracks = $buyer['tracks'];
            if (!is_array($tracks) || !array_is_list($tracks)) { $complete = false; continue; }
            foreach ($tracks as $track) {
                if (!is_array($track) && !is_object($track)) { $complete = false; continue; }
                $track = (array)$track;
                $id = self::number($track['id'] ?? null);
                if ($id === null || $id === 0) { $complete = false; continue; }
                if (isset($seen[$id])) { continue; }
                $seen[$id] = true;
                if (count($details) >= 20) { continue; }
                $record = self::record($track);
                unset($record['ttn']);
                // type is a string in the observed schema; do not assume that it is
                // a carrier code. Display it as supplied, using the existing safe text filter.
                if (isset($track['type']) && is_string($track['type'])) {
                    $type = self::record(['reason' => $track['type']]);
                    if (isset($type['reason'])) { $record['type'] = $type['reason']; }
                }
                $record['source_track'] = true;
                $details[] = $record;
            }
        }
        if (!$found) { return null; }
        if (!$matched) { return ['state'=>'unknown','count'=>null]; }
        // An empty/malformed tracks list is not proof of no complaints. Only count
        // complete, nonempty lists of identifiable records. Never expose raw IDs.
        $count = $complete && $seen ? count($seen) : null;
        return ['state'=>'match','count'=>$count,'details'=>$details];
    }

    /** Count candidates are restricted to recognized complaint fields and text, not arbitrary numbers. */
    private static function findSummary(mixed $data): array {
        $explicit = []; $generic = []; $visited = 0;
        $keys = ['complaintscount','complaintcount','countcomplaints','reportscount','reportcount',
            'countreports','refusalscount','refusalcount','countrefusals','noncollectioncount',
            'noncollectionscount','uncollectedcount','uncollectedorderscount','notreceivedcount',
            'notpickedupcount','countnotreceived','countnotpickedup','countnoncollection',
            'countnotreceivedorders','countnotpickeduporders','countuncollected','countrefused',
            'refusedcount','countrefusedorders'];
        $identity = ['phone','phonenumber','telephone','name','firstname','lastname','fio','fullname','recipient','customer','buyer','client'];
        $walk = static function (mixed $node, int $depth, bool $summaryContext) use (&$walk,&$visited,&$explicit,&$generic,$keys,$identity): void {
            if (++$visited > 300 || $depth > 7) { return; }
            if (is_string($node)) {
                $n = self::summaryCount($node);
                if ($n !== null && $n > 0) { $explicit[] = [$n, 'summary text']; }
                return;
            }
            if (!is_array($node) && !is_object($node)) { return; }
            $fields = (array)$node;
            $normalized = [];
            foreach (array_slice($fields,0,100,true) as $key=>$value) {
                if (is_string($key)) { $normalized[strtolower(preg_replace('/[^a-zA-Z0-9]/','',$key) ?? '')] = $value; }
            }
            $hasIdentity = (bool)array_intersect(array_keys($normalized), $identity);
            foreach ($normalized as $key=>$value) {
                $n = self::number($value);
                if ($n !== null && in_array($key,$keys,true)) { $explicit[] = [$n,$key]; }
                // Generic count is accepted only in the lookup summary or a buyer record,
                // never a pagination/metadata object and never as evidence of a clean result.
                if ($n !== null && $n > 0 && in_array($key,['count','cnt'],true)
                    && ($summaryContext && ($hasIdentity || count($normalized) === 1))
                    && !array_intersect(array_keys($normalized), ['page','pages','limit','offset','totalpages','countquery','pagination','perpage','ttn','trackingnumber','waybill'])) {
                    $generic[] = [$n,$key];
                }
            }
            foreach (array_slice($fields,0,100,true) as $key=>$value) {
                if (!is_array($value) && !is_object($value) && !is_string($value)) { continue; }
                $k = is_string($key) ? strtolower(preg_replace('/[^a-zA-Z0-9]/','',$key) ?? '') : '';
                if (in_array($k,['meta','metadata','pagination','query','params','request','error','errors','countquery','apikey','token'],true)) { continue; }
                $childSummary = $summaryContext && (is_int($key) || in_array($k,['data','result','results','buyer','customer','client','recipient','summary','buyers','customers','clients','recipients'],true));
                $walk($value,$depth+1,$childSummary);
            }
        };
        $walk($data,0,true);
        // Repeated anonymous totals can refer to distinct recipients; only accept one generic summary.
        if (!$explicit && count($generic)>1) { return ['count'=>null,'source'=>null,'conflict'=>true]; }
        $candidates = $explicit ?: $generic;
        $values = array_values(array_unique(array_column($candidates,0)));
        // Conflicting totals are not added or guessed. Explicit zero cannot override a positive candidate.
        if (count($values)>1 || ($values === [0] && $generic)) { return ['count'=>null,'source'=>null,'conflict'=>true]; }
        return ['count'=>$values[0] ?? null,'source'=>$candidates[0][1] ?? null,'conflict'=>false];
    }

    /** Recognize only explicitly named complaint lists; avoid counting customer rows as complaints. */
    private static function findComplaintList(mixed $data): ?array {
        $lists = []; $visited = 0;
        $walk = static function (mixed $node, int $depth) use (&$walk,&$lists,&$visited): void {
            if (++$visited>150 || $depth>4 || (!is_array($node) && !is_object($node))) { return; }
            foreach (array_slice((array)$node,0,50,true) as $key=>$value) {
                if (in_array($key,['complaints','reports'],true) && is_array($value) && array_is_list($value)) { $lists[]=$value; }
                elseif (is_int($key) || in_array($key,['data','result','results','buyer','customer','client','recipient','summary'],true)) { $walk($value,$depth+1); }
            }
        };
        $walk($data,0);
        return count($lists)===1 ? $lists[0] : null;
    }

    /** Recognize explicit provider summary wording, including HTML-split and NBSP text. */
    private static function summaryCount(string $value): ?int {
        if (strlen($value) > 32768) { return null; }
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = preg_replace('~<(script|style)\b[^>]*>.*?</\1\s*>~isu', ' ', $value) ?? '';
        $value = preg_replace('~</?(?:br|p|div|li|td|tr|strong|b|span)\b[^>]*>~iu', ' ', $value) ?? '';
        $text = trim(preg_replace('/[\s\p{Z}]+/u', ' ', strip_tags($value)) ?? '');
        if (preg_match('/(?:^|[\s:])(?:Покупець не забрав замовлення (?:наложкою|післяплатою|накладеним платежем)|Покупатель не забрал заказ наложенным платежом)\s*[:–—-]?\s*([1-9][0-9]{0,5})\s*(?:раз(?:ів|и|а)?)(?=$|[\s.!;,])/iu', $text, $m)) {
            return (int)$m[1];
        }
        if (preg_match('/^(?:Покупця (?:не знайдено|не знайдено в базі)|Покупатель не найден(?: в базе)?|Скарг не знайдено|Жалоб не найдено|Клієнта не знайдено(?: в базі)?)[.!]?$/iuD', $text)) { return 0; }
        return null;
    }

    /** Diagnostic field names/types only, never raw values, credentials or numeric keys. */
    private static function shape(mixed $value, int $depth=0): string {
        if ($depth>=5) { return get_debug_type($value); }
        if (is_array($value) && array_is_list($value)) {
            $shapes = [];
            foreach (array_slice($value,0,3) as $entry) { $shapes[] = self::shape($entry,$depth+1); }
            return substr('array[' . count($value) . ']' . ($shapes ? '(' . implode(' | ',array_unique($shapes)) . ')' : ''),0,1500);
        }
        if (is_array($value) || is_object($value)) {
            $parts=[];
            foreach (array_slice((array)$value,0,20,true) as $key=>$entry) {
                // Exclude dynamic keys such as phone numbers, names with spaces and token-like strings.
                $name=is_string($key) && preg_match('/^[a-zA-Z][a-zA-Z_]{0,31}$/D',$key) ? $key : '[field]';
                $parts[]=$name . ':' . self::shape($entry,$depth+1);
            }
            return substr('object{' . implode(', ',$parts) . '}',0,1500);
        }
        if (is_bool($value)) { return $value ? 'bool(true)' : 'bool(false)'; }
        if ($value === 0 || $value === '0') { return get_debug_type($value) . '(zero)'; }
        if ($value === '') { return 'string(empty)'; }
        return get_debug_type($value);
    }

    private static function number(mixed $value): ?int {
        return (is_int($value) || (is_string($value) && preg_match('/^[0-9]{1,9}$/D',$value))) && (float)$value>=0 && (float)$value<=999999999 ? (int)$value : null;
    }

    private static function record(array $row): array {
        $out=[];
        foreach (['date'=>['date','created_at','date_added','shipping_date','date_send','date_created'], 'reason'=>['reason','comment','description','text'], 'carrier'=>['carrier','delivery','type_track'], 'cost'=>['cost','loss','losses','damage']] as $field=>$aliases) {
            foreach ($aliases as $key) {
                $value=$row[$key] ?? null;
                if (!is_string($value) && !is_int($value) && !is_float($value)) { continue; }
                $value=trim(strip_tags((string)$value));
                // Bound text and suppress embedded telephone-like values.
                $value=preg_replace('/(?<!\d)\+?\d[\d ().-]{8,}\d(?!\d)/u','[redacted]',$value) ?? '';
                if ($field==='date') { $value=trim(strip_tags((string)$row[$key])); if (!preg_match('/^\d{1,4}[-.\/]\d{1,2}[-.\/]\d{1,4}(?:[ T]\d{2}:\d{2}(?::\d{2})?)?$/D',$value)) { continue; } }
                if ($field==='cost' && (!is_numeric($value) || (float)$value<0)) { continue; }
                if ($value!=='') { $out[$field]=function_exists('mb_substr')?mb_substr($value,0,500,'UTF-8'):substr($value,0,500); break; }
            }
        }
        $ttn=$row['ttn'] ?? $row['tracking_number'] ?? null;
        if ((is_string($ttn)||is_int($ttn)) && preg_match('/^[0-9]{6,30}$/D',(string)$ttn)) { $out['ttn']=(string)$ttn; }
        return $out;
    }

    public function lookup(string $phone): array {
        $phone = self::normalize($phone);
        if ($phone === null) {
            return ['state' => 'invalid', 'count' => null];
        }
        if (trim($this->key) === '') {
            return ['state' => 'error', 'count' => null, 'reason' => 'auth'];
        }
        $payload = ['id' => 10000, 'params' => ['phonenumber' => $phone, 'api_key' => $this->key]];
        try {
            $url = self::LOOKUP . '?' . http_build_query(['data' => json_encode($payload, JSON_THROW_ON_ERROR)], '', '&', PHP_QUERY_RFC3986);
            return self::interpret($this->request($url, null), $phone);
        } catch (\Throwable $e) {
            // Expose only fixed categories, never provider text, URL, phone or credentials.
            $reason = match ((int)$e->getCode()) {
                401, 403 => 'auth',
                429 => 'limit',
                1001 => 'network',
                1002 => 'schema',
                1003 => 'curl',
                default => 'http'
            };
            if ($e instanceof \JsonException) {
                $reason = 'schema';
            }
            $code = (int)$e->getCode();
            $result = ['state' => 'error', 'count' => null, 'reason' => $reason];
            if ($code >= 300 && $code <= 599) {
                $result['http_status'] = $code;
            }
            return $result;
        }
    }

    /**
     * Call only after explicit manager confirmation and authorization.
     * An ambiguous submission response must not be automatically retried.
     */
    public function report(array $fields): bool {
        $phone = self::normalize((string)($fields['phonenumber'] ?? ''));
        if ($phone === null || trim($this->key) === ''
            || !in_array($fields['type_track'] ?? null, [1, 4], true)
            || !preg_match('/^[0-9]{6,30}$/D', (string)($fields['ttn'] ?? ''))
            || trim((string)($fields['last_name'] ?? '')) === '') {
            throw new \InvalidArgumentException('Invalid BlackBox report fields');
        }
        $payload = ['id' => 10000, 'api_key' => $this->key, 'method' => 'add',
            'type_track' => $fields['type_track'], 'phonenumber' => $phone,
            'ttn' => (string)$fields['ttn'], 'last_name' => (string)$fields['last_name']];
        foreach (['first_name', 'comment', 'city', 'date'] as $name) {
            $payload[$name] = (string)($fields[$name] ?? '');
        }
        $cost = $fields['cost'] ?? 0;
        if (!is_numeric($cost) || !is_finite((float)$cost) || (float)$cost < 0) {
            throw new \InvalidArgumentException('Invalid delivery cost');
        }
        $payload['cost'] = (float)$cost;
        $result = $this->request(self::REPORT, $payload);
        $error = (array)($result['error'] ?? []);
        $code = self::number($error['code'] ?? null);
        if (in_array($code, [101,102,103,104,151,152,153,154], true)) { throw new \RuntimeException('BlackBox rejected report', $code); }
        return in_array($result['success'] ?? null, [true, 1, '1'], true) && empty($result['error']);
    }

    /** Follow only canonical HTTPS redirects on the provider's own hosts.
     * Keep credentials on the original API route; never follow arbitrary URLs.
     */
    public static function redirectTarget(string $current, string $next, int $status, bool $post): ?string {
        if (!in_array($status, $post ? [307, 308] : [301, 302, 303, 307, 308], true)) {
            return null;
        }
        $from = parse_url($current);
        $to = parse_url($next);
        if (!is_array($from) || !is_array($to) || ($to['scheme'] ?? '') !== 'https'
            || !in_array(strtolower($to['host'] ?? ''), ['blackbox.net.ua', 'www.blackbox.net.ua'], true)
            || isset($to['user']) || isset($to['pass']) || isset($to['fragment'])
            || (isset($to['port']) && $to['port'] !== 443)
            || rtrim($to['path'] ?? '', '/') !== rtrim($from['path'] ?? '', '/')
            || !in_array(rtrim($to['path'] ?? '', '/'), ['/api', '/api_v2'], true)) {
            return null;
        }
        // Rebuild the query from the original trusted request, not the Location header.
        $target = 'https://' . strtolower($to['host']) . $to['path'];
        if (isset($from['query'])) { $target .= '?' . $from['query']; }
        return $target === $current ? null : $target;
    }

    private function request(string $url, ?array $payload): array {
        if ($this->transport !== null) {
            return ($this->transport)($url, $payload);
        }
        if (!function_exists('curl_init')) {
            throw new \RuntimeException('BlackBox transport unavailable', 1003);
        }
        $deadline = microtime(true) + 8;
        for ($hop = 0; $hop <= 2; $hop++) {
            $remaining = (int)floor(($deadline - microtime(true)) * 1000);
            if ($remaining <= 0) { throw new \RuntimeException('BlackBox timeout', 1001); }
            $curl = curl_init($url);
            if ($curl === false) { throw new \RuntimeException('BlackBox transport unavailable', 1003); }
            $body = '';
            try {
                curl_setopt_array($curl, [
                    CURLOPT_RETURNTRANSFER => false, CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
                    CURLOPT_CONNECTTIMEOUT_MS => min(3000, $remaining), CURLOPT_TIMEOUT_MS => $remaining,
                    CURLOPT_HTTPHEADER => ['Accept: application/json', 'Cache-Control: no-cache'],
                    CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body): int {
                        if (strlen($body) + strlen($chunk) > 262144) { return 0; }
                        $body .= $chunk;
                        return strlen($chunk);
                    }
                ]);
                if ($payload !== null) {
                    curl_setopt_array($curl, [
                        CURLOPT_POST => true,
                        CURLOPT_POSTFIELDS => http_build_query($payload, '', '&', PHP_QUERY_RFC3986),
                        CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/x-www-form-urlencoded', 'Cache-Control: no-cache']
                    ]);
                }
                if (curl_exec($curl) === false) { throw new \RuntimeException('BlackBox transport failed', 1001); }
                $http = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
                if ($http !== 200) {
                    $next = self::redirectTarget($url, (string)curl_getinfo($curl, CURLINFO_REDIRECT_URL), $http, $payload !== null);
                    if ($next !== null && $hop < 2) { $url = $next; continue; }
                    // A non-2xx response may still contain a documented API rejection.
                    if ($http >= 400 && $http <= 599) {
                        $errorResponse = json_decode($body, false, 64);
                        if ($errorResponse instanceof \stdClass && !empty($errorResponse->error)) {
                            $errorCode = self::number(((array)$errorResponse->error)['code'] ?? null);
                            if (in_array($errorCode,[101,102,103,104,105,151,152,153,154],true)) {
                                return get_object_vars($errorResponse);
                            }
                        }
                    }
                    throw new \RuntimeException('BlackBox HTTP request failed', $http);
                }
                $data = json_decode($body, false, 64, JSON_THROW_ON_ERROR);
                if (!$data instanceof \stdClass) { throw new \RuntimeException('Unexpected BlackBox response', 1002); }
                return get_object_vars($data);
            } finally {
                unset($curl);
            }
        }
        throw new \RuntimeException('BlackBox redirect limit', 1001);
    }
}
