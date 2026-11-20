<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security;

/**
 * View grants for a platform administrator who must not change anything.
 */
final class PlatformReadPermissions
{
    /**
     * @param list<string> $permissions
     * @return list<string>
     */
    public static function only(array $permissions): array
    {
        $kept = [];
        foreach ($permissions as $permission) {
            if (self::isView($permission)) {
                $kept[$permission] = true;
            }
        }
        $list = array_keys($kept);
        sort($list);

        return $list;
    }

    public static function isView(string $permission): bool
    {
        // captainai.platform is the platform screen grant. Writes on that screen are refused by method.
        if ($permission === 'auth.password.change' || $permission === 'queuecommand.wallboard' || $permission === 'captainai.platform') {
            return true;
        }
        if (str_ends_with($permission, '.read') || str_ends_with($permission, '.reports')) {
            return !str_contains($permission, 'write')
                && !str_contains($permission, 'portal_open');
        }

        return false;
    }
}
