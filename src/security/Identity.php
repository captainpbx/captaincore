<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security;

/**
 * Authenticated principal. Not a Doctrine entity. Permissions are data.
 */
final readonly class Identity
{
    /**
     * @param list<string> $permissions
     */
    public function __construct(
        public string $id,
        public string $username,
        public ?string $email,
        public bool $isPlatformAdmin,
        public array $permissions,
        public bool $platformReadonly = false,
    ) {
    }

    /**
     * @return array{id: string, username: string, email: ?string, is_platform_admin: bool, platform_readonly: bool, permissions: list<string>}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'username' => $this->username,
            'email' => $this->email,
            'is_platform_admin' => $this->isPlatformAdmin,
            'platform_readonly' => $this->platformReadonly,
            'permissions' => $this->permissions,
        ];
    }
}
