<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Module;

/**
 * Told after a module is installed (tables created, registry row written), so other modules can
 * react: grant its permissions to the built-in roles, warm caches, and so on.
 */
interface ModuleInstallListener
{
    public function moduleInstalled(string $moduleId): void;
}
