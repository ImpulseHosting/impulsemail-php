<?php

declare(strict_types=1);

namespace ImpulseMail\Sdk;

final class Team
{
    public function __construct(private readonly Client $client)
    {
    }

    /**
     * List workspace team members (`GET /v1/team`).
     *
     * @return array<string, mixed>
     */
    public function list(): array
    {
        return $this->client->request('GET', '/v1/team');
    }

    /**
     * Invite a workspace team member (`POST /v1/team`).
     *
     * @return array<string, mixed>
     */
    public function invite(string $email, string $role, ?string $displayName = null): array
    {
        $body = ['email' => $email, 'role' => $role];
        if ($displayName !== null && $displayName !== '') {
            $body['display_name'] = $displayName;
        }
        return $this->client->request('POST', '/v1/team', $body);
    }

    /**
     * Update a team member's role (`PATCH /v1/team/{id}`).
     *
     * @return array<string, mixed>
     */
    public function updateRole(int|string $id, string $role): array
    {
        return $this->client->request('PATCH', '/v1/team/' . Client::safeIntId($id, 'team member id'), [
            'role' => $role,
        ]);
    }

    /**
     * Remove a team member (`DELETE /v1/team/{id}`).
     *
     * @return array<string, mixed>
     */
    public function remove(int|string $id): array
    {
        return $this->client->request('DELETE', '/v1/team/' . Client::safeIntId($id, 'team member id'));
    }
}
