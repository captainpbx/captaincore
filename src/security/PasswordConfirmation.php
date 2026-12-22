<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security;

/** Asks the signed-in person for the password again before a change with full power over the server. */
interface PasswordConfirmation
{
    /** False when it is wrong. Wrong answers count like failed sign-ins. */
    public function confirm(string $password, string $ip): bool;
}
