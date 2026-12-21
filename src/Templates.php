<?php

declare(strict_types=1);

namespace ImpulseMail\Sdk;

final class Templates
{
    public function __construct(private readonly Client $client)
    {
    }

    /**
     * List stored templates (`GET /v1/templates`).
     *
     * @return array<string, mixed>
     */
    public function list(): array
    {
        return $this->client->request('GET', '/v1/templates');
    }

    /**
     * Fetch a single stored template (`GET /v1/templates/{slug}`).
     *
     * @return array<string, mixed>
     */
    public function get(string $slug): array
    {
        return $this->client->request('GET', '/v1/templates/' . Client::safePathSegment($slug, 'slug'));
    }

    /**
     * Create or update a stored template (`POST /v1/templates`).
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function save(string $slug, array $params): array
    {
        $payload = $params;
        $payload['slug'] = $slug;
        return $this->client->request('POST', '/v1/templates', $payload);
    }

    /**
     * Delete a stored template (`DELETE /v1/templates/{slug}`).
     *
     * @return array<string, mixed>
     */
    public function delete(string $slug): array
    {
        return $this->client->request('DELETE', '/v1/templates/' . Client::safePathSegment($slug, 'slug'));
    }
}
