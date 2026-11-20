<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security;

final class Authorizer
{
    public function __construct(
        private readonly PermissionCatalog $permissions,
    ) {
    }

    public function can(?Identity $identity, string $permission): bool
    {
        if ($identity === null) {
            return false;
        }
        if (!$this->permissions->has($permission)) {
            return false;
        }
        if ($identity->isPlatformAdmin && !$identity->platformReadonly) {
            return true;
        }
        if ($identity->platformReadonly && !PlatformReadPermissions::isView($permission)) {
            return false;
        }

        return in_array($permission, $identity->permissions, true);
    }

    public function policy(string $permission): string
    {
        return $this->permission($permission);
    }

    public function cannot(?Identity $identity, string $permission): bool
    {
        return !$this->can($identity, $permission);
    }

    public function authorize(?Identity $identity, string $permission): void
    {
        if ($this->cannot($identity, $permission)) {
            throw new AccessDeniedException($permission);
        }
    }

    public function permission(string $name): string
    {
        if (!$this->permissions->has($name)) {
            throw new AccessDeniedException($name);
        }

        return $name;
    }
}
