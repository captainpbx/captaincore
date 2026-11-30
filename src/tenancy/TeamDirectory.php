<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Tenancy;

/**
 * Org teams (groups). Extensions/Users assign a primary team without importing Groups.
 */
interface TeamDirectory
{
    /**
     * @return list<array{id: string, name: string, seed_key: string|null}>
     */
    public function listTeams(): array;

    /**
     * One team by id. Null if missing. Must not scan the catalog.
     *
     * @return array{id: string, name: string, seed_key: string|null}|null
     */
    public function findTeam(string $id): ?array;

    /**
     * Seed defaults if needed, resolve team_id or name (empty → Organization-wide), optionally add the user.
     *
     * @return array{id: string, name: string}
     */
    public function resolveAndAssign(?string $teamId, ?string $teamName, ?string $ownerUserId): array;

    /**
     * Teams for a page of people. One query, keyed by user id. Missing users are omitted or [].
     *
     * Uses the given organization, or the selected one when null (a platform admin can list
     * an organization's people without selecting it).
     *
     * @param list<string> $userIds
     * @return array<string, list<array{id: string, name: string}>>
     */
    public function teamsForUsers(array $userIds, ?string $tenantId = null): array;
}
