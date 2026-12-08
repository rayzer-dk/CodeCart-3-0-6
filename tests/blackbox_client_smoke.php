<?php
declare(strict_types=1);
require_once __DIR__ . '/../upload/system/library/codecart/blackbox_client.php';
use CodeCart\Integration\BlackBoxClient;
function checkBlackBox(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
}
foreach (['0500000000', '+380 (50) 000-00-00', '00380500000000', '380500000000'] as $phone) {
    checkBlackBox(BlackBoxClient::normalize($phone) === '0500000000', 'Ukrainian phone normalization');
}
foreach (['', '+4512345678', '0500000000 ext 1', '123', '<script>'] as $phone) {
    checkBlackBox(BlackBoxClient::normalize($phone) === null, 'reject invalid or unsupported number');
}
checkBlackBox(BlackBoxClient::interpret(['success' => false, 'data' => []])['state'] === 'error', 'false success is not clean');
checkBlackBox(BlackBoxClient::interpret(['success' => true])['state'] === 'unknown', 'missing data is not clean');
checkBlackBox(BlackBoxClient::interpret(['success' => true, 'data' => new stdClass()])['state'] === 'unknown', 'empty object is not clean');
checkBlackBox(BlackBoxClient::interpret(['success' => true, 'data' => []]) === ['state' => 'clean', 'count' => 0], 'explicit empty list');
checkBlackBox(BlackBoxClient::interpret(['success' => true, 'data' => ['foo' => 1]])['count'] === null, 'do not count metadata');
$record = ['success' => true, 'data' => [['ttn' => '00000001'], ['ttn' => '00000001'], ['ttn' => '00000002']]];
checkBlackBox(BlackBoxClient::interpret($record) === ['state' => 'match', 'count' => 2], 'deduplicate identifiable waybills');
$requests = [];
$mock = new BlackBoxClient('mock-key +&', static function (string $url, ?array $payload) use (&$requests): array {
    $requests[] = [$url, $payload];
    return $payload === null ? ['success' => true, 'data' => []] : ['success' => true];
});
checkBlackBox($mock->lookup('+380500000000')['state'] === 'clean', 'lookup mock succeeds');
parse_str((string)parse_url($requests[0][0], PHP_URL_QUERY), $query);
$body = json_decode($query['data'], true, 32, JSON_THROW_ON_ERROR);
checkBlackBox($body['params']['phonenumber'] === '0500000000' && $body['params']['api_key'] === 'mock-key +&', 'lookup URL encodes the documented JSON payload');
checkBlackBox($requests[0][1] === null, 'lookup uses GET');
checkBlackBox($mock->report(['phonenumber' => '0500000000', 'type_track' => 1, 'ttn' => '00000001', 'last_name' => 'Fixture', 'cost' => 35.5]), 'confirmed report mock accepted');
checkBlackBox($requests[1][0] === 'https://blackbox.net.ua/api_v2' && $requests[1][1]['method'] === 'add' && $requests[1][1]['cost'] === 35.5, 'report uses expected HTTPS JSON protocol');
try {
    $mock->report(['phonenumber' => 'invalid']);
    throw new RuntimeException('FAIL: malformed report was accepted');
} catch (InvalidArgumentException $expected) {
    checkBlackBox(count($requests) === 2, 'invalid report sends no request');
}
$failed = new BlackBoxClient('mock-key', static function (): array { throw new RuntimeException('mock timeout'); });
checkBlackBox($failed->lookup('0500000000')['state'] === 'error', 'transport failure is not a clean result');
echo "PASS: BlackBox normalization, response states, distinct waybills, lookup and complaint payloads; mock transport only.\n";
