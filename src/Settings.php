<?php

declare(strict_types=1);

namespace ImpulseMail\Sdk;

final class Settings
{
    public function __construct(private readonly Client $client)
    {
    }

    /**
     * Fetch workspace tracking settings (`GET /v1/settings/tracking`).
     *
     * @return array<string, mixed>
     */
    public function getTracking(): array
    {
        return $this->client->request('GET', '/v1/settings/tracking');
    }

    /**
     * Update workspace tracking settings (`PATCH /v1/settings/tracking`).
     *
     * @param array<string, mixed> $opts
     * @return array<string, mixed>
     */
    public function updateTracking(array $opts): array
    {
        return $this->client->request('PATCH', '/v1/settings/tracking', $opts);
    }
}
