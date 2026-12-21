<?php

declare(strict_types=1);

namespace ImpulseMail\Sdk;

final class Events
{
    public function __construct(private readonly Client $client)
    {
    }

    /**
     * List delivery events (`GET /v1/events`).
     * Supports `type`, `domain`, `recipient`, `message_uid`, `tag`, `limit`, `cursor`.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function list(array $params = []): array
    {
        return $this->client->request('GET', '/v1/events' . Client::buildQuery($params));
    }
}
