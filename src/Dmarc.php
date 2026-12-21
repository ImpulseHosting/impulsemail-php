<?php

declare(strict_types=1);

namespace ImpulseMail\Sdk;

final class Dmarc
{
    public function __construct(private readonly Client $client)
    {
    }

    /**
     * Query DMARC aggregate reports (`GET /v1/dmarc/reports`).
     * Supports `domain`, `days`, `limit`.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function reports(array $params = []): array
    {
        return $this->client->request('GET', '/v1/dmarc/reports' . Client::buildQuery($params));
    }
}
