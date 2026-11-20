<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security;

use Symfony\Component\HttpFoundation\Request;

/**
 * Establish a web session from a local username/email + password.
 * Portal resolves extension@tenant to this login; it does not store a second password.
 */
interface PasswordAuthenticator
{
    /**
     * @return array{id: string, username: string, email: ?string, is_platform_admin: bool, permissions: list<string>}
     */
    public function login(Request $request, string $login, string $password): array;

    public function logout(): void;
}
