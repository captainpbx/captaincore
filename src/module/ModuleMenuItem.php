<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Module;

final readonly class ModuleMenuItem
{
    /**
     * @param 'platform'|'tenant'|'both' $scope
     */
    public function __construct(
        public string $id,
        public string $label,
        public string $category,
        public int $order,
        public string $path,
        public string $permission,
        public string $scope = 'both',
        public bool $hidden = false,
    ) {
    }
}
