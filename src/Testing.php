<?php

declare(strict_types=1);

namespace ImpulseMail\Sdk;

final class Testing
{
    public function __construct(private readonly Client $client)
    {
    }

    /**
     * Run a deliverability & DNS audit (`POST /v1/testing/audit`).
     *
     * @return array<string, mixed>
     */
    public function audit(string $domain): array
    {
        $clean = rawurldecode(Client::safeDomain($domain));
        return $this->client->request('POST', '/v1/testing/audit', ['domain' => $clean]);
    }
}
