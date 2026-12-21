<?php

declare(strict_types=1);

namespace ImpulseMail\Sdk;

use InvalidArgumentException;

final class Suppressions
{
    public function __construct(private readonly Client $client)
    {
    }

    /**
     * List suppressed email addresses (`GET /v1/suppressions`).
     * Supports `search`, `limit`, `cursor`.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function list(array $params = []): array
    {
        return $this->client->request('GET', '/v1/suppressions' . Client::buildQuery($params));
    }

    /**
     * Add an email address to the suppression list (`POST /v1/suppressions`).
     *
     * @return array<string, mixed>
     */
    public function add(string $email, string $reason = 'manual'): array
    {
        $clean = trim($email);
        if ($clean === '') {
            throw new InvalidArgumentException('Invalid email');
        }
        return $this->client->request('POST', '/v1/suppressions', [
            'email' => $clean,
            'reason' => $reason !== '' ? $reason : 'manual',
        ]);
    }

    /**
     * Remove an email address from the suppression list (`DELETE /v1/suppressions/{email}`).
     *
     * @return array<string, mixed>
     */
    public function remove(string $email): array
    {
        return $this->client->request('DELETE', '/v1/suppressions/' . Client::safePathSegment($email, 'email'));
    }
}
