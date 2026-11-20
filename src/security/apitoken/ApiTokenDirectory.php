<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security\ApiToken;

/** Port implemented by the apitokens module - validates live TENANT token rows for Bearer auth. */
interface ApiTokenDirectory
{
    /**
     * @return array{
     *   id: string,
     *   tenant_id: string,
     *   name: string,
     *   permissions: list<string>,
     *   access: array<string, string>,
     *   enabled: bool,
     *   revoked_at: ?string,
     *   expires_at: ?string
     * }|null
     */
    public function findActive(string $tenantId, string $tokenId): ?array;

    public function touchLastUsed(string $tenantId, string $tokenId): void;
}
