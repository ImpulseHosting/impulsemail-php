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

    /**
     * Validate a single email address before sending (`POST /v1/validate`).
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function validateEmail(string $email, array $options = []): array
    {
        return $this->client->request('POST', '/v1/validate', array_merge($options, ['email' => $email]));
    }

    /**
     * Validate up to 100 email addresses in one call (`POST /v1/validate/batch`).
     *
     * @param list<string> $emails
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function validateEmailBatch(array $emails, array $options = []): array
    {
        return $this->client->request('POST', '/v1/validate/batch', array_merge($options, ['emails' => array_values($emails)]));
    }

    /**
     * Run a pre-send content/spam and optional live seed placement test (`POST /v1/tests/placement`).
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function runPlacementTest(array $params): array
    {
        return $this->client->request('POST', '/v1/tests/placement', $params);
    }

    /**
     * List recent placement tests (`GET /v1/tests/placement`).
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function listPlacementTests(array $params = []): array
    {
        return $this->client->request('GET', '/v1/tests/placement' . Client::buildQuery($params));
    }

    /**
     * Fetch a single placement test and refresh live seed results (`GET /v1/tests/placement/{id}`).
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function getPlacementTest(string $testId, array $params = []): array
    {
        return $this->client->request('GET', '/v1/tests/placement/' . rawurlencode(trim($testId)) . Client::buildQuery($params));
    }
}
