<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security;

use Symfony\Component\HttpFoundation\Request;

/**
 * Session steps the user portal needs from Auth: signing in as a linked user
 * and the authenticator (MFA) gate on that session.
 */
interface UserSessionGate
{
    /**
     * @return array<string, mixed>
     */
    public function mfaSessionFlags(): array;

    public function reapplyMfaGate(Request $request): void;

    /**
     * @return array<string, mixed>
     */
    public function establishAsUser(string $userId, string $tenantId, ?string $actorUserId = null): array;
}
