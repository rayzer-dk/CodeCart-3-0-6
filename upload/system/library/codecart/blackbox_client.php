<?php
declare(strict_types=1);

namespace CodeCart\Integration;

/**
 * BlackBox transport, isolated from checkout and admin templates.
 * Protocol source: the supplied OpenCart 3.x BlackBox integration.
 * Never log the request URL, key, phone or raw response.
 */
final class BlackBoxClient {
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
    public static function interpret(array $response): array {
        $meta = [];
        $quota = self::number($response['count_query'] ?? null);
        if ($quota !== null) { $meta['quota'] = $quota; }
        if (!empty($response['error']) || !in_array($response['success'] ?? null, [true, 1, '1'], true)) {
            $error = (array)($response['error'] ?? []);
            $code = self::number($error['code'] ?? null);
            $reason = match ($code) { 101 => 'params', 102 => 'auth', 103 => 'missing', 104 => 'limit', 105 => 'server', default => 'api' };
            if ($code !== null) { $meta['api_code'] = $code; }
            return ['state'=>'error','count'=>null,'reason'=>$reason] + $meta;
        }
        $data = $response['data'] ?? null;
        $meta['schema'] = self::shape($data);
        if ($data === []) { return ['state'=>'clean','count'=>0] + $meta; }
        // Missing/null/false/empty object are undocumented: never infer a clean buyer.
        if (!is_array($data) && !is_object($data)) { return ['state'=>'unknown','count'=>null] + $meta; }
        $obj = (array)$data;
        if (!$obj) { return ['state'=>'unknown','count'=>null] + $meta; }
        $count = null;
        foreach (['complaints_count','complaint_count','count_complaints','reports_count','report_count'] as $key) {
            if (($n=self::number($obj[$key] ?? null)) !== null) { $count=$n; break; }
        }
        $list = is_array($data) && array_is_list($data) ? $data : null;
        $explicitList = false;
        foreach (['complaints','reports','records','reviews'] as $key) {
            if (isset($obj[$key]) && is_array($obj[$key]) && array_is_list($obj[$key])) { $list=$obj[$key]; $explicitList=in_array($key,['complaints','reports'],true); break; }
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
        if ($count === null && $list !== null && $list && $allValid && count($seen)===$valid && $valid>0) { $count=$valid; }
        if ($count === null && $explicitList && $allValid && $valid>0) { $count=$valid; }
        if ($count === 0 && $valid>0) { $count=null; }
        if ($count === 0 && $valid===0 && ($list===[] || $list===null)) { return ['state'=>'clean','count'=>0] + $meta; }
        // A nonempty undocumented container is only a provider record, not proof of complaints.
        return ['state'=>'match','count'=>$count,'details'=>$details] + $meta;
    }

    /** Diagnostic field names/types only, never raw values, credentials or numeric keys. */
    private static function shape(mixed $value, int $depth=0): string {
        if ($depth>=3) { return get_debug_type($value); }
        if (is_array($value) && array_is_list($value)) {
            return 'array[' . count($value) . ']' . ($value ? '(' . self::shape($value[0],$depth+1) . ')' : '');
        }
        if (is_array($value) || is_object($value)) {
            $parts=[];
            foreach (array_slice((array)$value,0,20,true) as $key=>$entry) {
                // Exclude dynamic keys such as phone numbers, names with spaces and token-like strings.
                $name=is_string($key) && preg_match('/^[a-zA-Z][a-zA-Z_]{0,31}$/D',$key) ? $key : '[field]';
                $parts[]=$name . ':' . self::shape($entry,$depth+1);
            }
            return substr('object{' . implode(', ',$parts) . '}',0,1000);
        }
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
            return self::interpret($this->request($url, null));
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
