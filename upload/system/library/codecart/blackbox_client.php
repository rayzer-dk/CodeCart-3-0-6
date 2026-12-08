<?php
declare(strict_types=1);

namespace CodeCart\Integration;

/**
 * BlackBox transport, isolated from checkout and admin templates.
 * Protocol source: the supplied OpenCart 3.x BlackBox integration.
 * Never log the request URL, key, phone or raw response.
 */
final class BlackBoxClient {
    private const LOOKUP = 'https://blackbox.net.ua/api/';
    private const REPORT = 'https://blackbox.net.ua/api_v2';

    public function __construct(private string $key, private ?\Closure $transport = null) {}

    /** Only Ukrainian phone numbers are supported by this integration. */
    public static function normalize(string $phone): ?string {
        if (!preg_match('/^[+0-9\s().-]+$/D', $phone)) {
            return null;
        }
        $digits = preg_replace('/\D/', '', $phone);
        if (strlen($digits) === 12 && str_starts_with($digits, '380')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 14 && str_starts_with($digits, '00380')) {
            $digits = substr($digits, 4);
        }
        return preg_match('/^0[0-9]{9}$/D', $digits) ? $digits : null;
    }

    /** Unknown schemas and service errors must never be treated as a clean result. */
    public static function interpret(array $response): array {
        if (!in_array($response['success'] ?? null, [true, 1, '1'], true)
            || !empty($response['error'])) {
            return ['state' => 'error', 'count' => null];
        }
        if (!array_key_exists('data', $response)) {
            // The supplied module does not document the negative-result schema.
            return ['state' => 'unknown', 'count' => null];
        }
        $data = $response['data'];
        if ($data === []) {
            return ['state' => 'clean', 'count' => 0];
        }
        if (is_array($data) && $data !== []) {
            // Count only a structured list with distinct waybills; do not count metadata fields.
            $count = null;
            if (array_is_list($data)) {
                $waybills = [];
                foreach ($data as $entry) {
                    $record = is_object($entry) ? get_object_vars($entry) : $entry;
                    $ttn = is_array($record) ? ($record['ttn'] ?? $record['tracking_number'] ?? null) : null;
                    if ((!is_string($ttn) && !is_int($ttn)) || !preg_match('/^[0-9]{6,30}$/D', (string)$ttn)) {
                        $waybills = [];
                        break;
                    }
                    $waybills[(string)$ttn] = true;
                }
                $count = $waybills ? count($waybills) : null;
            }
            return ['state' => 'match', 'count' => $count];
        }
        if (is_object($data) && get_object_vars($data) !== []) {
            return ['state' => 'match', 'count' => null];
        }
        return ['state' => 'unknown', 'count' => null];
    }

    public function lookup(string $phone): array {
        $phone = self::normalize($phone);
        if ($phone === null || trim($this->key) === '') {
            return ['state' => 'error', 'count' => null];
        }
        $payload = ['id' => 10000, 'params' => ['phonenumber' => $phone, 'api_key' => $this->key]];
        try {
            $url = self::LOOKUP . '?' . http_build_query(['data' => json_encode($payload, JSON_THROW_ON_ERROR)], '', '&', PHP_QUERY_RFC3986);
            return self::interpret($this->request($url, null));
        } catch (\Throwable $e) {
            return ['state' => 'error', 'count' => null];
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
        return in_array($result['success'] ?? null, [true, 1, '1'], true) && empty($result['error']);
    }

    private function request(string $url, ?array $payload): array {
        if ($this->transport !== null) {
            return ($this->transport)($url, $payload);
        }
        if (!function_exists('curl_init')) {
            throw new \RuntimeException('BlackBox transport unavailable');
        }
        $curl = curl_init($url);
        $body = '';
        try {
            curl_setopt_array($curl, [
                CURLOPT_RETURNTRANSFER => false, CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 8,
                CURLOPT_HTTPHEADER => ['Accept: application/json', 'Cache-Control: no-cache'],
                CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body): int {
                    if (strlen($body) + strlen($chunk) > 262144) {
                        return 0;
                    }
                    $body .= $chunk;
                    return strlen($chunk);
                }
            ]);
            if ($payload !== null) {
                curl_setopt_array($curl, [
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR),
                    CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json', 'Cache-Control: no-cache']
                ]);
            }
            if (curl_exec($curl) === false || curl_getinfo($curl, CURLINFO_HTTP_CODE) !== 200) {
                throw new \RuntimeException('BlackBox request failed');
            }
            // Preserve [] versus {}: an empty object is not proof of no complaints.
            $data = json_decode($body, false, 64, JSON_THROW_ON_ERROR);
            if (!$data instanceof \stdClass) {
                throw new \RuntimeException('Unexpected BlackBox response');
            }
            return get_object_vars($data);
        } finally {
            // PHP 8.5 deprecates curl_close(); CurlHandle is released automatically.
            unset($curl);
        }
    }
}
