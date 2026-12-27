<?php
declare(strict_types=1);
require dirname(__DIR__) . '/upload/system/storage/vendor/autoload.php';
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Pool;
use GuzzleHttp\Cookie\SetCookie;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Promise\EachPromise;
use GuzzleHttp\Promise\FulfilledPromise;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriRedactor;

function check(bool $valid, string $test): void {
    if (!$valid) { throw new RuntimeException('FAIL: ' . $test); }
    echo 'PASS: ' . $test . PHP_EOL;
}
ini_set('zend.exception_ignore_args', '0');
$history = [];
$handler = HandlerStack::create(new MockHandler([
    new Response(200, ['Content-Type' => 'application/json'], '{"ok":true}'),
    new Response(503, ['Content-Type' => 'text/plain'], 'temporarily unavailable'),
    new Response(200, [], 'first'),
    new Response(200, [], 'second'),
]));
$handler->push(Middleware::history($history));
$client = new Client(['handler' => $handler, 'base_uri' => 'https://example.invalid']);
$ok = $client->request('GET', '/fixture', ['query' => ['a'=>4]]);
check($ok->getStatusCode() === 200 && json_decode((string) $ok->getBody(), true)['ok'] === true && $history[0]['request']->getUri()->getQuery() === 'a=4', 'mock HTTP response, JSON and query preserved');
$fixtureSecret = 'MOCK-CREDENTIAL-ONLY';
try {
    $client->request('GET', '/fixture?token=' . $fixtureSecret, ['headers'=>['Authorization'=>'Bearer MOCK-HEADER-ONLY']]);
    throw new RuntimeException('FAIL: mock HTTP error absent');
} catch (RequestException $e) {
    $diagnostic = $e->getMessage() . $e->getTraceAsString();
    check(!str_contains($diagnostic, $fixtureSecret) && !str_contains($diagnostic, 'MOCK-HEADER-ONLY') && str_contains($diagnostic, '503') && str_contains($diagnostic, '/fixture'), 'mock HTTP error diagnostics redact sensitive URI and client options');
}
$uri = new Uri('https://example.invalid/path?token=fixture-only&keep=2#private');
$redacted = UriRedactor::redactFragment(UriRedactor::redactQueryValues($uri, ['token']));
check($redacted->getQuery() === 'token=***&keep=2' && $redacted->getFragment() === '***' && $uri->getQuery() === 'token=fixture-only&keep=2' && $uri->getFragment() === 'private', 'PSR-7 redacts named query and fragment without mutating original request URI');
$batch = Pool::batch($client, ['z' => new Request('GET', 'https://example.invalid/first'), 'a' => new Request('GET', 'https://example.invalid/second')]);
check(array_keys($batch) === ['z', 'a'] && (string)$batch['z']->getBody() === 'first' && (string)$batch['a']->getBody() === 'second', 'Guzzle Pool::batch retains input key order');
$admitted = 0;
$sequence = (static function() use (&$admitted) { for ($i=0; $i<3; $i++) { $admitted++; yield new FulfilledPromise($i); } })();
$aggregate = (new EachPromise($sequence, ['concurrency' => 1, 'fulfilled'=>static function() { throw new LogicException('fixture callback failure'); }]))->promise();
try {
    $aggregate->wait();
    throw new RuntimeException('FAIL: callback rejection absent');
} catch (LogicException $e) {
    check($e->getMessage() === 'fixture callback failure' && $aggregate->getState() === 'rejected' && $admitted === 1, 'Promises EachPromise rejects immediately and does not admit remaining work');
}
$expiry = SetCookie::fromString('demo=fixture; Expires=Mon, 31 Dec 2035 12:00:00 GMT');
// 2035-12-31 is Monday: deliberately inconsistent weekday on the second header.
$wrongWeekday = SetCookie::fromString('demo=fixture; Expires=Sat, 31 Dec 2035 12:00:00 GMT');
check($expiry->getExpires() === strtotime('2035-12-31 12:00:00 UTC') && $wrongWeekday->getExpires() === $expiry->getExpires(), 'Guzzle 8.9.1 cookie Expires ignores incorrect weekday');
