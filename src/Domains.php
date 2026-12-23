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

    /**
     * Register a sending domain (`POST /v1/domains`).
     *
     * @return array<string, mixed>
     */
    public function create(string $domain, ?string $listUnsubMode = null): array
    {
        $clean = rawurldecode(Client::safeDomain($domain));
        $body = ['domain' => $clean];
        if ($listUnsubMode !== null && $listUnsubMode !== '') {
            $body['list_unsub_mode'] = $listUnsubMode;
        }
        return $this->client->request('POST', '/v1/domains', $body);
    }

    /**
     * Fetch a sending domain and its DNS records (`GET /v1/domains/{domain}`).
     *
     * @return array<string, mixed>
     */
    public function get(string $domain): array
    {
        return $this->client->request('GET', '/v1/domains/' . Client::safeDomain($domain));
    }

    /**
     * Update sending domain settings (`PATCH /v1/domains/{domain}`).
     *
     * @param array<string, mixed> $opts
     * @return array<string, mixed>
     */
    public function update(string $domain, array $opts): array
    {
        return $this->client->request('PATCH', '/v1/domains/' . Client::safeDomain($domain), $opts);
    }

    /**
     * Delete a sending domain (`DELETE /v1/domains/{domain}`).
     *
     * @return array<string, mixed>
     */
    public function delete(string $domain): array
    {
        return $this->client->request('DELETE', '/v1/domains/' . Client::safeDomain($domain));
    }

    /**
     * Trigger immediate DNS verification for a domain (`POST /v1/domains/{domain}/verify`).
     *
     * @return array<string, mixed>
     */
    public function verify(string $domain): array
    {
        return $this->client->request('POST', '/v1/domains/' . Client::safeDomain($domain) . '/verify', []);
    }

    /**
     * Run a deliverability and DNS readiness audit (`GET /v1/domains/{domain}/audit`).
     *
     * @return array<string, mixed>
     */
    public function audit(string $domain): array
    {
        return $this->client->request('GET', '/v1/domains/' . Client::safeDomain($domain) . '/audit');
    }

    /**
     * Fetch BIMI configuration for a domain (`GET /v1/domains/{domain}/bimi`).
     *
     * @return array<string, mixed>
     */
    public function bimiGet(string $domain): array
    {
        return $this->client->request('GET', '/v1/domains/' . Client::safeDomain($domain) . '/bimi');
    }

    /**
     * Remove BIMI configuration for a domain (`DELETE /v1/domains/{domain}/bimi`).
     *
     * @return array<string, mixed>
     */
    public function bimiDelete(string $domain): array
    {
        return $this->client->request('DELETE', '/v1/domains/' . Client::safeDomain($domain) . '/bimi');
    }

    /**
     * Fetch Hosted MTA-STS & TLS-RPT policy (`GET /v1/domains/{domain}/mtasts`).
     *
     * @return array<string, mixed>
     */
    public function mtastsGet(string $domain): array
    {
        return $this->client->request('GET', '/v1/domains/' . Client::safeDomain($domain) . '/mtasts');
    }

    /**
     * Save Hosted MTA-STS & TLS-RPT policy (`PUT /v1/domains/{domain}/mtasts`).
     *
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    public function mtastsSet(string $domain, array $body): array
    {
        return $this->client->request('PUT', '/v1/domains/' . Client::safeDomain($domain) . '/mtasts', $body);
    }

    /**
     * Delete Hosted MTA-STS policy (`DELETE /v1/domains/{domain}/mtasts`).
     *
     * @return array<string, mixed>
     */
    public function mtastsDelete(string $domain): array
    {
        return $this->client->request('DELETE', '/v1/domains/' . Client::safeDomain($domain) . '/mtasts');
    }
}
