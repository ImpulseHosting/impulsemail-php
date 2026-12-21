<?php

declare(strict_types=1);

namespace ImpulseMail\Sdk;

final class Reports
{
    public function __construct(private readonly Client $client)
    {
    }

    /**
     * Fetch deliverability summary report (`GET /v1/reports/summary`).
     * Supports `days`, `domain`.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function summary(array $params = []): array
    {
        return $this->client->request('GET', '/v1/reports/summary' . Client::buildQuery($params));
    }

    /**
     * Fetch time-series chart data (`GET /v1/reports/charts`).
     * Supports `days`, `domain`, `tag`.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function charts(array $params = []): array
    {
        return $this->client->request('GET', '/v1/reports/charts' . Client::buildQuery($params));
    }
}
