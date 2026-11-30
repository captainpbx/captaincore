<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Tenancy;

final class EmptyTeamDirectory implements TeamDirectory
{
    public function listTeams(): array
    {
        return [];
    }

    public function findTeam(string $id): ?array
    {
        return $id === '' ? null : null;
    }

    public function resolveAndAssign(?string $teamId, ?string $teamName, ?string $ownerUserId): array
    {
        $name = trim((string) $teamName);
        if ($name === '') {
            $name = 'Organization-wide';
        }

        return ['id' => $teamId ?? '', 'name' => $name];
    }

    public function teamsForUsers(array $userIds, ?string $tenantId = null): array
    {
        $out = [];
        foreach ($userIds as $id) {
            $out[(string) $id] = [];
        }

        return $out;
    }
}
