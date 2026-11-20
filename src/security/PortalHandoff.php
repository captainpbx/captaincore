<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security;

/**
 * Admin → portal secure open: issue a one-time ticket under the admin session,
 * then consume it on the portal session surface (separate cookie).
 */
interface PortalHandoff
{
    /**
     * @return array{ticket: string, expires_in: int, open_path: string}
     */
    public function issueForExtension(string $extensionId): array;

    /**
     * Establish a portal session for the ticket's target user.
     *
     * @return array{id: string, username: string, email: ?string, is_platform_admin: bool, permissions: list<string>}
     */
    public function consume(string $ticket): array;
}
