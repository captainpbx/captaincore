<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security;

use CaptainPbx\CaptainCore\Module\ModuleCatalog;

final class PermissionCatalog
{
    /** @var list<string>|null */
    private ?array $all = null;

    public function __construct(
        private readonly ModuleCatalog $modules,
    ) {
    }

    /**
     * @return list<string>
     */
    public function all(): array
    {
        if ($this->all === null) {
            $found = [];
            foreach ($this->modules->all() as $manifest) {
                foreach ($manifest->permissions as $permission) {
                    $found[$permission] = true;
                }
            }
            $ids = array_keys($found);
            sort($ids);
            $this->all = $ids;
        }

        return $this->all;
    }

    public function has(string $permission): bool
    {
        return in_array($permission, $this->all(), true);
    }
}
