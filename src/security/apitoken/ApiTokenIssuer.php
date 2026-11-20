<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security\ApiToken;

/**
 * Lets a module give an integration its own API token (for example a Captain Connect app) without
 * depending on the API tokens module. The caller must be signed in with api.tokens.write.
 */
interface ApiTokenIssuer
{
    /**
     * @param array<string, string> $access resource => none|read|write|admin (see TokenAccessExpander)
     * @return array{id: string, refresh_token: string, access_token: string, expires_in: int}
     */
    public function issue(string $name, array $access, ?string $notes = null): array;

    public function revoke(string $id): void;
}
