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

    /** @param array<string, mixed> $params @return array<string, mixed> */
    public function compile(array $params): array
    {
        return $this->client->request('POST', '/v1/templates/compile', $params);
    }

    /** @return array<string, mixed> */
    public function listLayouts(): array
    {
        return $this->client->request('GET', '/v1/layouts');
    }

    /** @param array<string, mixed> $params @return array<string, mixed> */
    public function saveLayout(array $params): array
    {
        return $this->client->request('POST', '/v1/layouts', $params);
    }

    /** @return array<string, mixed> */
    public function getLayout(string $slug): array
    {
        return $this->client->request('GET', '/v1/layouts/' . Client::safePathSegment($slug, 'slug'));
    }

    /** @return array<string, mixed> */
    public function deleteLayout(string $slug): array
    {
        return $this->client->request('DELETE', '/v1/layouts/' . Client::safePathSegment($slug, 'slug'));
    }

    /** @return array<string, mixed> */
    public function listTopics(): array
    {
        return $this->client->request('GET', '/v1/topics');
    }

    /** @param array<string, mixed> $params @return array<string, mixed> */
    public function saveTopic(array $params): array
    {
        return $this->client->request('POST', '/v1/topics', $params);
    }

    /** @return array<string, mixed> */
    public function deleteTopic(string $slug): array
    {
        return $this->client->request('DELETE', '/v1/topics/' . Client::safePathSegment($slug, 'slug'));
    }

    /** @return array<string, mixed> */
    public function getPreferences(string $email): array
    {
        return $this->client->request('GET', '/v1/preferences/' . rawurlencode(trim($email)));
    }

    /** @param array<string, string|bool> $topics @return array<string, mixed> */
    public function updatePreferences(string $email, array $topics): array
    {
        return $this->client->request('PUT', '/v1/preferences/' . rawurlencode(trim($email)), ['topics' => $topics]);
    }
}
