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

    /**
     * Fetch Domain Shield summary (`GET /v1/shield/summary`).
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function shieldSummary(array $params = []): array
    {
        return $this->client->request('GET', '/v1/shield/summary' . Client::buildQuery($params));
    }

    /**
     * Query RFC 8460 SMTP TLS-RPT reports (`GET /v1/tlsrpt/reports`).
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function tlsrptReports(array $params = []): array
    {
        return $this->client->request('GET', '/v1/tlsrpt/reports' . Client::buildQuery($params));
    }

    /**
     * Fetch AI Deliverability Advisor score, grade, and prioritized fixes (`GET /v1/deliverability/advisor`).
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function deliverabilityAdvisor(array $params = []): array
    {
        return $this->client->request('GET', '/v1/deliverability/advisor' . Client::buildQuery($params));
    }

    /**
     * Fetch Google Postmaster Tools daily domain metrics (`GET /v1/reputation/postmaster`).
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function postmasterStats(array $params = []): array
    {
        return $this->client->request('GET', '/v1/reputation/postmaster' . Client::buildQuery($params));
    }

    /**
     * Fetch Microsoft SNDS daily IP reputation snapshots (`GET /v1/reputation/snds`).
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function sndsStats(array $params = []): array
    {
        return $this->client->request('GET', '/v1/reputation/snds' . Client::buildQuery($params));
    }
}
