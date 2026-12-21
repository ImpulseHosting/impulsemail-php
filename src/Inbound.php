<?php

declare(strict_types=1);

namespace ImpulseMail\Sdk;

final class Inbound
{
    public function __construct(private readonly Client $client)
    {
    }

    /**
     * List inbound routing rules (`GET /v1/inbound`).
     *
     * @return array<string, mixed>
     */
    public function list(): array
    {
        return $this->client->request('GET', '/v1/inbound');
    }

    /**
     * Create or update an inbound webhook route (`PUT /v1/inbound/{domain}`).
     *
     * @return array<string, mixed>
     */
    public function set(string $domain, string $webhookUrl, ?bool $enabled = null): array
    {
        $body = ['webhook_url' => $webhookUrl];
        if ($enabled !== null) {
            $body['enabled'] = $enabled;
        }
        return $this->client->request('PUT', '/v1/inbound/' . Client::safeDomain($domain), $body);
    }

    /**
     * Delete an inbound webhook route (`DELETE /v1/inbound/{domain}`).
     *
     * @return array<string, mixed>
     */
    public function delete(string $domain): array
    {
        return $this->client->request('DELETE', '/v1/inbound/' . Client::safeDomain($domain));
    }
}
