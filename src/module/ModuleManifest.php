<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Module;

final readonly class ModuleManifest
{
    /**
     * @param list<string> $depends
     * @param list<string> $permissions
     * @param list<ModuleMenuItem> $menu
     * @param list<array{id: string, label: string, order: int}> $menuCategories
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $version,
        public string $description,
        public bool $implemented,
        public bool $core,
        public array $depends,
        public array $permissions,
        public string $apiPrefix,
        public array $menu,
        public string $path,
        public array $menuCategories = [],
        /** False keeps the module out of a fresh system; an admin installs it from Module Manager. */
        public bool $preinstall = true,
    ) {
    }
}
