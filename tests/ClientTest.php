<?php

declare(strict_types=1);

namespace ImpulseMail\Sdk\Tests;

use ImpulseMail\Sdk\ApiException;
use ImpulseMail\Sdk\Client;
use ImpulseMail\Sdk\Webhooks;
use InvalidArgumentException;
use RuntimeException;

if (!class_exists(\PHPUnit\Framework\TestCase::class)) {
    abstract class BaseTestCase
    {
        protected function assertSame(mixed $expected, mixed $actual, string $msg = ''): void
        {
            if ($expected !== $actual) {
                throw new RuntimeException(
                    ($msg !== '' ? $msg . ': ' : '') . 'Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true)
                );
            }
        }

        protected function assertTrue(bool $cond, string $msg = ''): void
        {
            if (!$cond) {
                throw new RuntimeException($msg !== '' ? $msg : 'Expected true, got false');
            }
        }

        protected function assertFalse(bool $cond, string $msg = ''): void
        {
            if ($cond) {
                throw new RuntimeException($msg !== '' ? $msg : 'Expected false, got true');
            }
        }

        protected function assertArrayHasKey(string|int $key, array $arr, string $msg = ''): void
        {
            if (!array_key_exists($key, $arr)) {
                throw new RuntimeException($msg !== '' ? $msg : "Array missing key {$key}");
            }
        }

        protected function assertArrayNotHasKey(string|int $key, array $arr, string $msg = ''): void
        {
            if (array_key_exists($key, $arr)) {
                throw new RuntimeException($msg !== '' ? $msg : "Array unexpectedly has key {$key}");
            }
        }
    }
} else {
    abstract class BaseTestCase extends \PHPUnit\Framework\TestCase
    {
    }
}

final class ClientTest extends BaseTestCase
{
    /** @var array<string, mixed>|null */
    private ?array $lastRequest = null;

    /**
     * @param array<int, array{status: int, headers?: array<string, string>, body: string|array<string, mixed>}> $responses
     */
    private function makeClient(array $responses, string $baseUrl = 'https://mail.example.com'): Client
    {
        $queue = $responses;
        $this->lastRequest = null;
        $transport = function (string $method, string $url, array $headers, ?string $body, int $timeoutMs) use (&$queue): array {
            $this->lastRequest = [
                'method' => $method,
                'url' => $url,
                'headers' => $headers,
                'rawBody' => $body,
                'body' => $body !== null ? json_decode($body, true) : null,
                'timeoutMs' => $timeoutMs,
            ];
            $next = array_shift($queue);
            if ($next === null) {
                return ['status' => 404, 'headers' => [], 'body' => '{"error":"not_found"}'];
            }
            $respBody = is_array($next['body']) ? json_encode($next['body']) : (string) $next['body'];
            return [
                'status' => $next['status'],
                'headers' => $next['headers'] ?? ['Content-Type' => 'application/json'],
                'body' => (string) $respBody,
            ];
        };

        return new Client('imk_live_php', $baseUrl, 15000, $transport);
    }

    public function testConstructorValidationAndBaseUrlNormalization(): void
    {
        $prevKey = getenv('IMPULSEMAIL_API_KEY');
        $prevUrl = getenv('IMPULSEMAIL_BASE_URL');
        putenv('IMPULSEMAIL_API_KEY');
        putenv('IMPULSEMAIL_BASE_URL');

        try {
            $threwKey = false;
            try {
                new Client(null, 'https://mail.example.com');
            } catch (InvalidArgumentException) {
                $threwKey = true;
            }
            $this->assertTrue($threwKey, 'Missing API key should throw');

            $capturedDefaultUrl = '';
            $defaultClient = new Client(
                'imk_only',
                null,
                15000,
                function (string $method, string $url) use (&$capturedDefaultUrl): array {
                    $capturedDefaultUrl = $url;
                    return ['status' => 200, 'headers' => ['Content-Type' => 'application/json'], 'body' => '{"domains":[],"total":0}'];
                },
            );
            $defaultClient->domains->list();
            $this->assertSame('https://api.impulsemail.io/v1/domains', $capturedDefaultUrl);

            $client = $this->makeClient(
                [['status' => 200, 'body' => ['domains' => [['domain' => 'example.com', 'verified' => true]]]]],
                'https://mail.example.com/v1/',
            );
            $res = $client->domains->list();
            $this->assertSame('https://mail.example.com/v1/domains', $this->lastRequest['url']);
            $this->assertSame('Bearer imk_live_php', $this->lastRequest['headers']['Authorization']);
            $this->assertSame('example.com', $res['domains'][0]['domain']);
        } finally {
            if ($prevKey !== false) {
                putenv('IMPULSEMAIL_API_KEY=' . $prevKey);
            }
            if ($prevUrl !== false) {
                putenv('IMPULSEMAIL_BASE_URL=' . $prevUrl);
            }
        }
    }

    public function testSendEmailWithMapTagsAndIdempotencyHeader(): void
    {
        $client = $this->makeClient([
            ['status' => 202, 'body' => ['message_uid' => 'm_php_01', 'accepted' => 1, 'suppressed' => []]],
        ]);

        $res = $client->emails->send([
            'from' => 'Acme <hello@example.com>',
            'to' => ['u@example.org'],
            'cc' => 'cc@example.org',
            'bcc' => 'bcc@example.org',
            'reply_to' => 'reply@example.com',
            'subject' => 'Receipt #99',
            'html' => '<p>Thanks</p>',
            'text' => 'Thanks',
            'headers' => ['X-App' => 'billing'],
            'attachments' => [
                ['filename' => 'note.txt', 'content' => base64_encode('hello'), 'content_type' => 'text/plain'],
            ],
            'tags' => ['campaign' => 'receipt', 'region' => 'us'],
            'stream' => 'transactional',
            'send_at' => '2026-12-08T10:00:00Z',
            'template_id' => 'receipt',
            'template_vars' => ['amount' => '19.00'],
            'idempotency_key' => 'receipt-99',
        ]);

        $this->assertSame('m_php_01', $res['message_uid']);
        $this->assertSame('POST', $this->lastRequest['method']);
        $this->assertSame('https://mail.example.com/v1/send', $this->lastRequest['url']);
        $this->assertSame('receipt-99', $this->lastRequest['headers']['Idempotency-Key']);
        $this->assertArrayNotHasKey('idempotency_key', $this->lastRequest['body']);
        $this->assertSame(
            [
                ['name' => 'campaign', 'value' => 'receipt'],
                ['name' => 'region', 'value' => 'us'],
            ],
            $this->lastRequest['body']['tags'],
        );
    }

    public function testSendEmailPreservesListTags(): void
    {
        $client = $this->makeClient([
            ['status' => 202, 'body' => ['message_uid' => 'm_php_02', 'accepted' => 1, 'suppressed' => []]],
        ]);

        $client->emails->send([
            'from' => 'hello@example.com',
            'to' => 'u@example.org',
            'subject' => 'Hi',
            'text' => 'Body',
            'tags' => [['name' => 'kind', 'value' => 'welcome']],
        ]);

        $this->assertSame([['name' => 'kind', 'value' => 'welcome']], $this->lastRequest['body']['tags']);
        $this->assertArrayNotHasKey('Idempotency-Key', $this->lastRequest['headers']);
    }

    public function testBatchGetCancelAndResend(): void
    {
        $client = $this->makeClient([
            ['status' => 202, 'body' => ['results' => [['index' => 0, 'status' => 202, 'message_uid' => 'm_b1']], 'accepted' => 1, 'failed' => 0]],
            ['status' => 200, 'body' => ['message_uid' => 'm_b1', 'events' => [['type' => 'delivered']]]],
            ['status' => 200, 'body' => ['message_uid' => 'm_b1', 'status' => 'cancelled']],
            ['status' => 202, 'body' => ['message_uid' => 'm_b2', 'resent_from' => 'm_b1', 'accepted' => 1, 'suppressed' => []]],
        ]);

        $batch = $client->emails->batch([
            [
                'from' => 'hello@example.com',
                'to' => 'u@example.org',
                'subject' => 'One',
                'text' => '1',
                'tags' => ['slot' => '1'],
                'idempotency_key' => 'per-msg-1',
            ],
        ], 'batch-hdr-1');

        $this->assertSame(1, $batch['accepted']);
        $this->assertSame('batch-hdr-1', $this->lastRequest['headers']['Idempotency-Key']);
        $this->assertSame('per-msg-1', $this->lastRequest['body']['messages'][0]['idempotency_key']);
        $this->assertSame([['name' => 'slot', 'value' => '1']], $this->lastRequest['body']['messages'][0]['tags']);

        $msg = $client->emails->get('m_b1');
        $this->assertSame('GET', $this->lastRequest['method']);
        $this->assertSame('https://mail.example.com/v1/messages/m_b1', $this->lastRequest['url']);
        $this->assertSame('delivered', $msg['events'][0]['type']);

        $cancelled = $client->emails->cancel('m_b1');
        $this->assertSame('DELETE', $this->lastRequest['method']);
        $this->assertSame('https://mail.example.com/v1/messages/m_b1/schedule', $this->lastRequest['url']);
        $this->assertSame('cancelled', $cancelled['status']);

        $resent = $client->emails->resend('m_b1');
        $this->assertSame('POST', $this->lastRequest['method']);
        $this->assertSame('https://mail.example.com/v1/messages/m_b1/resend', $this->lastRequest['url']);
        $this->assertSame('m_b2', $resent['message_uid']);
    }

    public function testTemplatesCrudAndDomainsList(): void
    {
        $client = $this->makeClient([
            ['status' => 200, 'body' => ['templates' => [['slug' => 'welcome']], 'total' => 1]],
            ['status' => 200, 'body' => ['slug' => 'welcome', 'html' => '<p>Hi</p>']],
            ['status' => 201, 'body' => ['slug' => 'welcome', 'name' => 'Welcome', 'html' => '<p>Hi</p>']],
            ['status' => 200, 'body' => ['slug' => 'welcome', 'deleted' => true]],
            ['status' => 200, 'body' => ['domains' => [['domain' => 'example.com', 'status' => 'verified']], 'total' => 1]],
        ]);

        $listed = $client->templates->list();
        $this->assertSame(1, $listed['total']);
        $this->assertSame('GET', $this->lastRequest['method']);

        $tpl = $client->templates->get('welcome');
        $this->assertSame('https://mail.example.com/v1/templates/welcome', $this->lastRequest['url']);
        $this->assertSame('<p>Hi</p>', $tpl['html']);

        $saved = $client->templates->save('welcome', ['name' => 'Welcome', 'subject' => 'Hi', 'html' => '<p>Hi</p>']);
        $this->assertSame('POST', $this->lastRequest['method']);
        $this->assertSame('https://mail.example.com/v1/templates', $this->lastRequest['url']);
        $this->assertSame('welcome', $this->lastRequest['body']['slug']);
        $this->assertSame('Welcome', $saved['name']);

        $deleted = $client->templates->delete('welcome');
        $this->assertSame('DELETE', $this->lastRequest['method']);
        $this->assertSame('https://mail.example.com/v1/templates/welcome', $this->lastRequest['url']);
        $this->assertTrue($deleted['deleted']);

        $domains = $client->domains->list();
        $this->assertSame('GET', $this->lastRequest['method']);
        $this->assertSame('https://mail.example.com/v1/domains', $this->lastRequest['url']);
        $this->assertSame('verified', $domains['domains'][0]['status']);
    }

    public function testApiExceptionOnHttpErrors(): void
    {
        $client = $this->makeClient([
            [
                'status' => 429,
                'headers' => ['Content-Type' => 'application/json', 'Retry-After' => '120'],
                'body' => ['error' => 'quota_exceeded', 'detail' => 'monthly cap reached'],
            ],
            [
                'status' => 502,
                'headers' => ['Content-Type' => 'text/plain'],
                'body' => 'Bad Gateway',
            ],
        ]);

        $caught = null;
        try {
            $client->emails->send(['from' => 'a@example.com', 'to' => 'b@example.org', 'text' => 'hi']);
        } catch (ApiException $e) {
            $caught = $e;
        }
        $this->assertTrue($caught instanceof ApiException);
        $this->assertSame(429, $caught->getStatusCode());
        $this->assertSame('quota_exceeded', $caught->getErrorCode());
        $this->assertSame('monthly cap reached', $caught->getDetail());
        $this->assertSame(120, $caught->getRetryAfter());

        $caught502 = null;
        try {
            $client->domains->list();
        } catch (ApiException $e) {
            $caught502 = $e;
        }
        $this->assertTrue($caught502 instanceof ApiException);
        $this->assertSame(502, $caught502->getStatusCode());
        $this->assertSame('http_502', $caught502->getErrorCode());
        $this->assertSame('Bad Gateway', $caught502->getDetail());
    }

    public function testWebhookHmacVerification(): void
    {
        $secret = 'whsec_php_secret';
        $rawBody = '{"event_uid":"ev_1","type":"delivered"}';
        $now = 1765000000;
        $sig = Webhooks::sign($rawBody, $now, $secret);

        $this->assertTrue(str_starts_with($sig, 'sha256='));
        $this->assertSame(71, strlen($sig));
        $this->assertTrue(Webhooks::verify($rawBody, (string) $now, $sig, $secret, 300, $now + 15));
        $this->assertFalse(Webhooks::verify($rawBody, $now, 'sha256=' . str_repeat('0', 64), $secret, 300, $now));
        $this->assertFalse(Webhooks::verify($rawBody . 'x', $now, $sig, $secret, 300, $now));
        $this->assertFalse(Webhooks::verify($rawBody, $now, $sig, $secret, 300, $now + 301));
        $this->assertFalse(Webhooks::verify($rawBody, 'bad-ts', $sig, $secret, 300, $now));
        $this->assertFalse(Webhooks::verify($rawBody, $now, $sig, '', 300, $now));

        $this->assertTrue(Webhooks::verifyHeaders(
            $rawBody,
            ['X-Impulse-Timestamp' => (string) $now, 'x-impulse-signature' => $sig],
            $secret,
            300,
            $now + 1,
        ));

        $client = $this->makeClient([]);
        $this->assertTrue($client->webhooks->verify($rawBody, $now, $sig, $secret, 300, $now));
    }

    public function testClonePreservesApiKeyAndUnserializeAndMissingKeyThrow(): void
    {
        $capturedAuth = '';
        $client = new Client(
            'imk_clone_secret_987654',
            'https://api.example.test',
            30000,
            function (string $method, string $url, array $headers, ?string $body) use (&$capturedAuth): array {
                $capturedAuth = (string) ($headers['Authorization'] ?? '');
                return ['status' => 200, 'body' => '{"domains":[],"total":0}'];
            }
        );

        // Cloned client preserves the API key, rebinds sub-services cleanly without
        // modifying readonly properties (PHP 8.1/8.2 compatible), and still redacts print_r.
        $refClient = new \ReflectionClass(Client::class);
        foreach (['emails', 'templates', 'domains', 'webhooks', 'events', 'suppressions', 'dmarc', 'settings', 'reports', 'testing', 'credentials', 'inbound', 'team'] as $prop) {
            $this->assertFalse(
                $refClient->getProperty($prop)->isReadOnly(),
                "Client::\${$prop} must not be readonly so __clone() works on PHP 8.1 and 8.2"
            );
        }
        $cloned = clone $client;
        $this->assertTrue($cloned->domains !== $client->domains, 'cloned client must rebind sub-services');
        $cloned->domains->list();
        $this->assertSame('Bearer imk_clone_secret_987654', $capturedAuth);
        $this->assertFalse(str_contains(print_r($cloned, true), 'imk_clone_secret_987654'));

        // Unserializing a serialized client (without Closure transport) must throw RuntimeException
        $plainClient = new Client('imk_serialize_secret_12345', 'https://api.example.test');
        $serialized = serialize($plainClient);
        $this->assertFalse(str_contains($serialized, 'imk_serialize_secret_12345'));
        $threwUnserialize = false;
        try {
            unserialize($serialized);
        } catch (\RuntimeException $e) {
            $threwUnserialize = true;
        }
        $this->assertTrue($threwUnserialize, 'unserialize(Client) must throw RuntimeException');

        // A Client constructed without constructor (no WeakMap entry) must throw instead of sending empty Bearer
        $ref = new \ReflectionClass(Client::class);
        /** @var Client $ghost */
        $ghost = $ref->newInstanceWithoutConstructor();
        $threwMissing = false;
        try {
            $ghost->request('GET', '/domains');
        } catch (\RuntimeException $e) {
            $threwMissing = str_contains($e->getMessage(), 'API key');
        }
        $this->assertTrue($threwMissing, 'Client with missing WeakMap key must throw RuntimeException');

        // Trimmed signature verification tolerates surrounding whitespace
        $wsSecret = 'whsec_trim_test';
        $wsBody = '{"type":"delivered"}';
        $wsNow = 1765000000;
        $wsSig = Webhooks::sign($wsBody, $wsNow, $wsSecret);
        $this->assertTrue(Webhooks::verify($wsBody, $wsNow, "  {$wsSig}  ", $wsSecret, 300, $wsNow));
    }

    public function testFullV11ApiParityAndUserAgent(): void
    {
        $ok = static fn (array $body = ['ok' => true]): array => ['status' => 200, 'body' => $body];
        $client = $this->makeClient([
            ['status' => 201, 'body' => ['domain' => 'example.com', 'list_unsub_mode' => 'oneclick']],
            $ok(['domain' => 'example.com', 'verified' => true]),
            $ok(['domain' => 'example.com', 'is_default' => true]),
            $ok(['domain' => 'example.com', 'verified' => true]),
            $ok(['domain' => 'example.com', 'audit' => ['score' => 95]]),
            $ok(['domain' => 'example.com', 'enabled' => true]),
            $ok(['domain' => 'example.com', 'deleted' => true]),
            $ok(['domain' => 'example.com', 'deleted' => true]),
            $ok(['webhooks' => [['id' => 7]], 'total' => 1]),
            ['status' => 201, 'body' => ['id' => 7, 'secret' => 'whsec_new']],
            $ok(['id' => 7]),
            $ok(['id' => 7, 'events' => ['bounced']]),
            $ok(['id' => 7, 'delivered' => true, 'status_code' => 200]),
            $ok(['deliveries' => [['id' => 91]], 'total' => 1]),
            $ok(['ok' => true, 'delivery_id' => 92]),
            $ok(['ok' => true]),
            $ok(['id' => 7, 'deleted' => true]),
            $ok(['events' => [['event_uid' => 'ev_1']]]),
            $ok(['suppressions' => [['email' => 'bad@example.org']]]),
            ['status' => 201, 'body' => ['email' => 'bad@example.org', 'suppressed' => true]],
            $ok(['email' => 'bad@example.org', 'deleted' => true]),
            $ok(['total_reports' => 3]),
            $ok(['track_opens' => true, 'track_clicks' => false]),
            $ok(['track_opens' => false, 'track_clicks' => true]),
            $ok(['days' => 30, 'totals' => ['delivered' => 98]]),
            $ok(['days' => 7, 'series' => [['delivered' => 42]]]),
            $ok(['domain' => 'example.com', 'score' => 92]),
            $ok(['credentials' => [['id' => 12]]]),
            ['status' => 201, 'body' => ['id' => 13, 'secret' => 'imk_new']],
            $ok(['id' => 13, 'revoked' => true]),
            $ok(['routes' => [['domain' => 'example.com']]]),
            $ok(['domain' => 'example.com', 'enabled' => true]),
            $ok(['domain' => 'example.com', 'deleted' => true]),
            $ok(['members' => [['id' => 5, 'role' => 'developer']]]),
            ['status' => 201, 'body' => ['id' => 6, 'role' => 'admin']],
            $ok(['id' => 6, 'role' => 'viewer']),
            $ok(['id' => 6, 'removed' => true]),
            $ok(['ok' => true, 'status' => 'healthy']),
        ]);

        // Domains
        $res = $client->domains->create('Example.COM.', 'oneclick');
        $this->assertSame('impulsemail-php/0.3.0', $this->lastRequest['headers']['User-Agent']);
        $this->assertSame('POST', $this->lastRequest['method']);
        $this->assertSame('https://mail.example.com/v1/domains', $this->lastRequest['url']);
        $this->assertSame(['domain' => 'example.com', 'list_unsub_mode' => 'oneclick'], $this->lastRequest['body']);
        $this->assertSame('example.com', $res['domain']);

        $client->domains->get('example.com');
        $this->assertSame('https://mail.example.com/v1/domains/example.com', $this->lastRequest['url']);

        $client->domains->update('example.com', ['list_unsub_mode' => 'mailto', 'is_default' => true]);
        $this->assertSame('PATCH', $this->lastRequest['method']);
        $this->assertSame(['list_unsub_mode' => 'mailto', 'is_default' => true], $this->lastRequest['body']);

        $client->domains->verify('example.com');
        $this->assertSame('POST', $this->lastRequest['method']);
        $this->assertSame('https://mail.example.com/v1/domains/example.com/verify', $this->lastRequest['url']);

        $client->domains->audit('example.com');
        $this->assertSame('GET', $this->lastRequest['method']);
        $this->assertSame('https://mail.example.com/v1/domains/example.com/audit', $this->lastRequest['url']);

        $client->domains->bimiGet('example.com');
        $this->assertSame('GET', $this->lastRequest['method']);
        $this->assertSame('https://mail.example.com/v1/domains/example.com/bimi', $this->lastRequest['url']);

        $client->domains->bimiDelete('example.com');
        $this->assertSame('DELETE', $this->lastRequest['method']);
        $this->assertSame('https://mail.example.com/v1/domains/example.com/bimi', $this->lastRequest['url']);

        $client->domains->delete('example.com');
        $this->assertSame('DELETE', $this->lastRequest['method']);
        $this->assertSame('https://mail.example.com/v1/domains/example.com', $this->lastRequest['url']);

        // Webhooks
        $client->webhooks->list();
        $this->assertSame('https://mail.example.com/v1/webhooks', $this->lastRequest['url']);

        $client->webhooks->create('https://hooks.example.com/ev', ['delivered', 'bounced']);
        $this->assertSame('POST', $this->lastRequest['method']);
        $this->assertSame(['url' => 'https://hooks.example.com/ev', 'events' => ['delivered', 'bounced']], $this->lastRequest['body']);

        $client->webhooks->get(7);
        $this->assertSame('https://mail.example.com/v1/webhooks/7', $this->lastRequest['url']);

        $client->webhooks->update(7, ['events' => ['bounced']]);
        $this->assertSame('PATCH', $this->lastRequest['method']);
        $this->assertSame('https://mail.example.com/v1/webhooks/7', $this->lastRequest['url']);

        $client->webhooks->test(7, 'delivered');
        $this->assertSame('POST', $this->lastRequest['method']);
        $this->assertSame('https://mail.example.com/v1/webhooks/7/test', $this->lastRequest['url']);
        $this->assertSame(['event_type' => 'delivered'], $this->lastRequest['body']);

        $client->webhooks->listDeliveries(7, 25);
        $this->assertSame('GET', $this->lastRequest['method']);
        $this->assertSame('https://mail.example.com/v1/webhooks/7/deliveries?limit=25', $this->lastRequest['url']);

        $client->webhooks->replayDelivery(91);
        $this->assertSame('POST', $this->lastRequest['method']);
        $this->assertSame('https://mail.example.com/v1/webhooks/deliveries/91/replay', $this->lastRequest['url']);

        $client->webhooks->replayEvent(7, 'ev_1');
        $this->assertSame('POST', $this->lastRequest['method']);
        $this->assertSame('https://mail.example.com/v1/webhooks/7/replay-event', $this->lastRequest['url']);
        $this->assertSame(['event_uid' => 'ev_1'], $this->lastRequest['body']);

        $client->webhooks->delete(7);
        $this->assertSame('DELETE', $this->lastRequest['method']);
        $this->assertSame('https://mail.example.com/v1/webhooks/7', $this->lastRequest['url']);

        // Events
        $client->events->list([
            'type' => 'bounced',
            'domain' => 'example.com',
            'recipient' => 'bad@example.org',
            'message_uid' => 'm_1',
            'tag' => 'campaign:promo',
            'limit' => 50,
            'cursor' => 10,
        ]);
        $this->assertSame(
            'https://mail.example.com/v1/events?type=bounced&domain=example.com&recipient=bad%40example.org&message_uid=m_1&tag=campaign%3Apromo&limit=50&cursor=10',
            $this->lastRequest['url'],
        );

        // Suppressions
        $client->suppressions->list(['search' => 'bad@', 'limit' => 20, 'cursor' => 0]);
        $this->assertSame('https://mail.example.com/v1/suppressions?search=bad%40&limit=20&cursor=0', $this->lastRequest['url']);

        $client->suppressions->add('bad@example.org', 'manual');
        $this->assertSame('POST', $this->lastRequest['method']);
        $this->assertSame(['email' => 'bad@example.org', 'reason' => 'manual'], $this->lastRequest['body']);

        $client->suppressions->remove('bad@example.org');
        $this->assertSame('DELETE', $this->lastRequest['method']);
        $this->assertSame('https://mail.example.com/v1/suppressions/bad%40example.org', $this->lastRequest['url']);

        // DMARC
        $client->dmarc->reports(['domain' => 'example.com', 'days' => 14, 'limit' => 30]);
        $this->assertSame('https://mail.example.com/v1/dmarc/reports?domain=example.com&days=14&limit=30', $this->lastRequest['url']);

        // Settings
        $client->settings->getTracking();
        $this->assertSame('https://mail.example.com/v1/settings/tracking', $this->lastRequest['url']);

        $client->settings->updateTracking(['track_opens' => false, 'track_clicks' => true, 'tracking_domain' => 't.example.com']);
        $this->assertSame('PATCH', $this->lastRequest['method']);
        $this->assertSame('https://mail.example.com/v1/settings/tracking', $this->lastRequest['url']);

        // Reports
        $client->reports->summary(['days' => 30, 'domain' => 'example.com']);
        $this->assertSame('https://mail.example.com/v1/reports/summary?days=30&domain=example.com', $this->lastRequest['url']);

        $client->reports->charts(['days' => 7, 'domain' => 'example.com', 'tag' => 'env:prod']);
        $this->assertSame('https://mail.example.com/v1/reports/charts?days=7&domain=example.com&tag=env%3Aprod', $this->lastRequest['url']);

        // Testing
        $client->testing->audit('Example.COM.');
        $this->assertSame('POST', $this->lastRequest['method']);
        $this->assertSame('https://mail.example.com/v1/testing/audit', $this->lastRequest['url']);
        $this->assertSame(['domain' => 'example.com'], $this->lastRequest['body']);

        // Credentials
        $client->credentials->list();
        $this->assertSame('https://mail.example.com/v1/credentials', $this->lastRequest['url']);

        $client->credentials->create(['kind' => 'api', 'scope' => 'send', 'label' => 'Worker']);
        $this->assertSame('POST', $this->lastRequest['method']);
        $this->assertSame(['kind' => 'api', 'scope' => 'send', 'label' => 'Worker'], $this->lastRequest['body']);

        $client->credentials->revoke(13);
        $this->assertSame('DELETE', $this->lastRequest['method']);
        $this->assertSame('https://mail.example.com/v1/credentials/13', $this->lastRequest['url']);

        // Inbound
        $client->inbound->list();
        $this->assertSame('https://mail.example.com/v1/inbound', $this->lastRequest['url']);

        $client->inbound->set('example.com', 'https://hooks.example.com/in', true);
        $this->assertSame('PUT', $this->lastRequest['method']);
        $this->assertSame('https://mail.example.com/v1/inbound/example.com', $this->lastRequest['url']);
        $this->assertSame(['webhook_url' => 'https://hooks.example.com/in', 'enabled' => true], $this->lastRequest['body']);

        $client->inbound->delete('example.com');
        $this->assertSame('DELETE', $this->lastRequest['method']);
        $this->assertSame('https://mail.example.com/v1/inbound/example.com', $this->lastRequest['url']);

        // Team
        $client->team->list();
        $this->assertSame('https://mail.example.com/v1/team', $this->lastRequest['url']);

        $client->team->invite('new@example.com', 'admin', 'Ada');
        $this->assertSame('POST', $this->lastRequest['method']);
        $this->assertSame(['email' => 'new@example.com', 'role' => 'admin', 'display_name' => 'Ada'], $this->lastRequest['body']);

        $client->team->updateRole(6, 'viewer');
        $this->assertSame('PATCH', $this->lastRequest['method']);
        $this->assertSame('https://mail.example.com/v1/team/6', $this->lastRequest['url']);
        $this->assertSame(['role' => 'viewer'], $this->lastRequest['body']);

        $client->team->remove(6);
        $this->assertSame('DELETE', $this->lastRequest['method']);
        $this->assertSame('https://mail.example.com/v1/team/6', $this->lastRequest['url']);

        // Health
        $h = $client->health();
        $this->assertSame('GET', $this->lastRequest['method']);
        $this->assertSame('https://mail.example.com/healthz', $this->lastRequest['url']);
        $this->assertTrue($h['ok']);
    }

    public function testRejectsPathTraversalAndInvalidSegments(): void
    {
        $client = $this->makeClient([]);
        $badCalls = [
            fn () => $client->domains->get('../etc/passwd'),
            fn () => $client->domains->bimiGet('evil.com/../../x'),
            fn () => $client->suppressions->remove('../admin'),
            fn () => $client->templates->get('foo/bar'),
            fn () => $client->emails->get("..\\secret"),
            fn () => $client->webhooks->get('../1'),
            fn () => $client->webhooks->get(0),
            fn () => $client->webhooks->replayDelivery(-5),
            fn () => $client->credentials->revoke('1/2'),
            fn () => $client->team->remove('0'),
            fn () => $client->inbound->delete('../bad'),
        ];
        foreach ($badCalls as $idx => $fn) {
            $threw = false;
            try {
                $fn();
            } catch (InvalidArgumentException) {
                $threw = true;
            }
            $this->assertTrue($threw, "Expected InvalidArgumentException for bad call #{$idx}");
        }
    }
}
