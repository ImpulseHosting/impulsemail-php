<?php

declare(strict_types=1);

namespace ImpulseMail\Sdk;

final class Emails
{
    public function __construct(private readonly Client $client)
    {
    }

    /**
     * Send a single email (`POST /v1/send`).
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function send(array $params): array
    {
        $headers = [];
        if (isset($params['idempotency_key']) && trim((string) $params['idempotency_key']) !== '') {
            $headers['Idempotency-Key'] = trim((string) $params['idempotency_key']);
        }
        $payload = self::preparePayload($params, false);
        return $this->client->request('POST', '/v1/send', $payload, $headers);
    }

    /**
     * Send a batch of up to 50 emails (`POST /v1/send/batch`).
     *
     * @param array<int, array<string, mixed>> $messages
     * @return array<string, mixed>
     */
    public function batch(array $messages, ?string $idempotencyKey = null): array
    {
        $encoded = [];
        foreach ($messages as $message) {
            $encoded[] = self::preparePayload($message, true);
        }
        $headers = [];
        if ($idempotencyKey !== null && trim($idempotencyKey) !== '') {
            $headers['Idempotency-Key'] = trim($idempotencyKey);
        }
        return $this->client->request('POST', '/v1/send/batch', ['messages' => $encoded], $headers);
    }

    /**
     * Retrieve a message timeline (`GET /v1/messages/{messageUid}`).
     *
     * @return array<string, mixed>
     */
    public function get(string $messageUid): array
    {
        return $this->client->request('GET', '/v1/messages/' . Client::safePathSegment($messageUid, 'message_uid'));
    }

    /**
     * Cancel a scheduled message (`DELETE /v1/messages/{messageUid}/schedule`).
     *
     * @return array<string, mixed>
     */
    public function cancel(string $messageUid): array
    {
        return $this->client->request('DELETE', '/v1/messages/' . Client::safePathSegment($messageUid, 'message_uid') . '/schedule');
    }

    /**
     * Resend a retained message (`POST /v1/messages/{messageUid}/resend`).
     *
     * @return array<string, mixed>
     */
    public function resend(string $messageUid): array
    {
        return $this->client->request('POST', '/v1/messages/' . Client::safePathSegment($messageUid, 'message_uid') . '/resend');
    }

    /**
     * List pending scheduled messages (`GET /v1/scheduled`).
     *
     * @return array<string, mixed>
     */
    public function listScheduled(): array
    {
        return $this->client->request('GET', '/v1/scheduled');
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private static function preparePayload(array $params, bool $keepIdempotencyKey): array
    {
        $payload = $params;
        if (!$keepIdempotencyKey) {
            unset($payload['idempotency_key']);
        } elseif (!isset($payload['idempotency_key']) || trim((string) $payload['idempotency_key']) === '') {
            unset($payload['idempotency_key']);
        }

        if (array_key_exists('tags', $payload) && $payload['tags'] !== null) {
            $payload['tags'] = self::normalizeTags($payload['tags']);
        }

        foreach ($payload as $key => $value) {
            if ($value === null) {
                unset($payload[$key]);
            }
        }

        return $payload;
    }

    /**
     * Normalize either `[['name' => 'k', 'value' => 'v']]` or `['k' => 'v']`
     * into the canonical `[['name' => ..., 'value' => ...]]` list shape.
     *
     * @param array<mixed> $tags
     * @return array<int, array{name: string, value: string}>
     */
    private static function normalizeTags(array $tags): array
    {
        if ($tags === []) {
            return [];
        }
        if (array_is_list($tags)) {
            $out = [];
            foreach ($tags as $item) {
                if (is_array($item) && isset($item['name'])) {
                    $out[] = [
                        'name' => (string) $item['name'],
                        'value' => (string) ($item['value'] ?? ''),
                    ];
                }
            }
            return $out;
        }
        $out = [];
        foreach ($tags as $name => $value) {
            $out[] = [
                'name' => (string) $name,
                'value' => (string) $value,
            ];
        }
        return $out;
    }
}
