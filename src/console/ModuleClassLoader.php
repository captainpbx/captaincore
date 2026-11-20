<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Console;

/**
 * Fallback for community modules not covered by the repo autoloader.
 * Maps CaptainPbx\Modules\{Name}\… onto modules/{id}/backend/… with lowercase directories.
 */
final class ModuleClassLoader
{
    public static function register(string $modulesDirectory): void
    {
        spl_autoload_register(static function (string $class) use ($modulesDirectory): void {
            $path = captain_module_class_to_path($modulesDirectory, $class);
            if ($path !== null) {
                require $path;
            }
        });
    }
}
