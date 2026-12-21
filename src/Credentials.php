<?php

declare(strict_types=1);

namespace ImpulseMail\Sdk;

final class Credentials
{
    public function __construct(private readonly Client $client)
    {
    }

    /**
     * List API and SMTP credentials (`GET /v1/credentials`).
     *
     * @return array<string, mixed>
     */
    public function list(): array
    {
        return $this->client->request('GET', '/v1/credentials');
    }

    /**
     * Create a new API or SMTP credential (`POST /v1/credentials`).
     *
     * @param array<string, mixed> $opts
     * @return array<string, mixed>
     */
    public function create(array $opts = []): array
    {
        return $this->client->request('POST', '/v1/credentials', $opts);
    }

    /**
     * Revoke a credential (`DELETE /v1/credentials/{id}`).
     *
     * @return array<string, mixed>
     */
    public function revoke(int|string $id): array
    {
        return $this->client->request('DELETE', '/v1/credentials/' . Client::safeIntId($id, 'credential id'));
    }
}
