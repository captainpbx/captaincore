<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Asterisk;

/**
 * Tenant AMI/ARI login names. Distinct from PJSIP endpoints and web identity.
 */
final class ManagerUserName
{
    public static function ami(string $tenantSlug, string $label): string
    {
        return $tenantSlug . '-ami-' . $label;
    }

    public static function ari(string $tenantSlug, string $label): string
    {
        return $tenantSlug . '-ari-' . $label;
    }
}
