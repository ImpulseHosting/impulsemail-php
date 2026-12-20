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
        foreach (['emails', 'templates', 'domains', 'webhooks'] as $prop) {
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
}
