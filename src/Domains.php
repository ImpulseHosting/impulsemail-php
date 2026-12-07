<?php

declare(strict_types=1);

namespace ImpulseMail\Sdk;

final class Domains
{
    public function __construct(private readonly Client $client)
    {
    }

    /**
     * List configured sending domains (`GET /v1/domains`).
     *
     * @return array<string, mixed>
     */
    public function list(): array
    {
        return $this->client->request('GET', '/v1/domains');
    }
}
