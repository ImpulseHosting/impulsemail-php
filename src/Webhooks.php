<?php

declare(strict_types=1);

namespace ImpulseMail\Sdk;

use InvalidArgumentException;
use RuntimeException;

final class Webhooks
{
    public const DEFAULT_TOLERANCE_SECONDS = 300;
    private const SIGNATURE_PREFIX = 'sha256=';

    public function __construct(private readonly ?Client $client = null)
    {
    }

    private function requireClient(): Client
    {
        if ($this->client === null) {
            throw new RuntimeException('Webhooks API methods require an ImpulseMail\\Sdk\\Client instance.');
        }
        return $this->client;
    }

    /**
     * List configured webhook endpoints (`GET /v1/webhooks`).
     *
     * @return array<string, mixed>
     */
    public function list(): array
    {
        return $this->requireClient()->request('GET', '/v1/webhooks');
    }

    /**
     * Create a signed HTTPS webhook endpoint (`POST /v1/webhooks`).
     *
     * @param array<int, string>|null $events
     * @return array<string, mixed>
     */
    public function create(string $url, ?array $events = null): array
    {
        $body = ['url' => $url];
        if ($events !== null) {
            $body['events'] = array_values($events);
        }
        return $this->requireClient()->request('POST', '/v1/webhooks', $body);
    }

    /**
     * Fetch a single webhook endpoint (`GET /v1/webhooks/{id}`).
     *
     * @return array<string, mixed>
     */
    public function get(int|string $id): array
    {
        return $this->requireClient()->request('GET', '/v1/webhooks/' . Client::safeIntId($id, 'webhook id'));
    }

    /**
     * Update a webhook endpoint (`PATCH /v1/webhooks/{id}`).
     *
     * @param array<string, mixed> $opts
     * @return array<string, mixed>
     */
    public function update(int|string $id, array $opts): array
    {
        return $this->requireClient()->request('PATCH', '/v1/webhooks/' . Client::safeIntId($id, 'webhook id'), $opts);
    }

    /**
     * Delete a webhook endpoint (`DELETE /v1/webhooks/{id}`).
     *
     * @return array<string, mixed>
     */
    public function delete(int|string $id): array
    {
        return $this->requireClient()->request('DELETE', '/v1/webhooks/' . Client::safeIntId($id, 'webhook id'));
    }

    /**
     * Send a signed test event to a webhook endpoint (`POST /v1/webhooks/{id}/test`).
     *
     * @return array<string, mixed>
     */
    public function test(int|string $id, ?string $eventType = null): array
    {
        $body = ($eventType !== null && $eventType !== '') ? ['event_type' => $eventType] : [];
        return $this->requireClient()->request(
            'POST',
            '/v1/webhooks/' . Client::safeIntId($id, 'webhook id') . '/test',
            $body,
        );
    }

    /**
     * List recent delivery attempts for a webhook (`GET /v1/webhooks/{id}/deliveries`).
     *
     * @return array<string, mixed>
     */
    public function listDeliveries(int|string $id, ?int $limit = null): array
    {
        $seg = Client::safeIntId($id, 'webhook id');
        $qs = $limit !== null ? Client::buildQuery(['limit' => $limit]) : '';
        return $this->requireClient()->request('GET', '/v1/webhooks/' . $seg . '/deliveries' . $qs);
    }

    /**
     * Replay a recorded webhook delivery attempt (`POST /v1/webhooks/deliveries/{deliveryId}/replay`).
     *
     * @return array<string, mixed>
     */
    public function replayDelivery(int|string $deliveryId): array
    {
        $seg = Client::safeIntId($deliveryId, 'delivery id');
        return $this->requireClient()->request('POST', '/v1/webhooks/deliveries/' . $seg . '/replay', []);
    }

    /**
     * Replay an event to a configured webhook endpoint (`POST /v1/webhooks/{id}/replay-event`).
     *
     * @return array<string, mixed>
     */
    public function replayEvent(int|string $id, string $eventUid): array
    {
        $seg = Client::safeIntId($id, 'webhook id');
        $cleanUid = trim($eventUid);
        if ($cleanUid === '') {
            throw new InvalidArgumentException('Invalid event_uid');
        }
        return $this->requireClient()->request(
            'POST',
            '/v1/webhooks/' . $seg . '/replay-event',
            ['event_uid' => $cleanUid],
        );
    }

    /**
     * Compute the X-Impulse-Signature header value (`sha256=<hex>`) matching the
     * mail gateway's `webhook_signature()` implementation:
     * HMAC-SHA256(secret, "<timestamp>." . rawBody).
     */
    public static function sign(string $rawBody, string|int $timestamp, string $secret): string
    {
        $ts = self::parseTimestamp($timestamp);
        if ($ts === null) {
            throw new InvalidArgumentException('Invalid webhook timestamp');
        }
        if ($secret === '') {
            throw new InvalidArgumentException('Webhook signing secret is required');
        }

        $digest = hash_hmac('sha256', $ts . '.' . $rawBody, $secret);
        return self::SIGNATURE_PREFIX . $digest;
    }

    /**
     * Verify a webhook signature using constant-time comparison and a timestamp replay window.
     */
    public static function verify(
        string $rawBody,
        string|int $timestamp,
        string $signature,
        string $secret,
        int $toleranceSeconds = self::DEFAULT_TOLERANCE_SECONDS,
        ?int $now = null,
    ): bool {
        $trimmedSig = trim($signature);
        if ($secret === '' || !str_starts_with($trimmedSig, self::SIGNATURE_PREFIX)) {
            return false;
        }
        $ts = self::parseTimestamp($timestamp);
        if ($ts === null) {
            return false;
        }
        if ($toleranceSeconds <= 0) {
            return false;
        }
        $current = $now ?? time();
        if (abs($current - $ts) > $toleranceSeconds) {
            return false;
        }

        $expected = self::sign($rawBody, $ts, $secret);
        return hash_equals($expected, $trimmedSig);
    }

    /**
     * Convenience helper that reads X-Impulse-Timestamp and X-Impulse-Signature
     * case-insensitively from an HTTP headers map.
     *
     * @param array<string, string|array<int, string>> $headers
     */
    public static function verifyHeaders(
        string $rawBody,
        array $headers,
        string $secret,
        int $toleranceSeconds = self::DEFAULT_TOLERANCE_SECONDS,
        ?int $now = null,
    ): bool {
        $ts = '';
        $sig = '';
        foreach ($headers as $name => $value) {
            $lower = strtolower((string) $name);
            $val = is_array($value) ? (string) ($value[0] ?? '') : (string) $value;
            if ($lower === 'x-impulse-timestamp') {
                $ts = $val;
            } elseif ($lower === 'x-impulse-signature') {
                $sig = $val;
            }
        }

        return self::verify($rawBody, $ts, $sig, $secret, $toleranceSeconds, $now);
    }

    private static function parseTimestamp(string|int $timestamp): ?int
    {
        if (is_int($timestamp)) {
            return $timestamp > 0 ? $timestamp : null;
        }
        $trimmed = trim($timestamp);
        if ($trimmed === '' || !ctype_digit($trimmed)) {
            return null;
        }
        $parsed = (int) $trimmed;
        return $parsed > 0 ? $parsed : null;
    }
}
