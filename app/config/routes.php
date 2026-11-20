<?php

declare(strict_types=1);

use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * Attribute routes. Module HTTP trees live under CAPTAIN_MODULES_DIR
 * (dev: /usr/src/captainpbx-modules, appliance: /opt/captainpbx/modules).
 */
return static function (RoutingConfigurator $routes): void {
    $captaincore = dirname(__DIR__, 2);
    $routes->import($captaincore . '/src/http/', 'attribute');
    $routes->import($captaincore . '/src/destination/', 'attribute');

    $modules = function_exists('captain_modules_dir') ? captain_modules_dir() : dirname($captaincore) . '/captainpbx-modules';
    foreach (captain_module_dirs_in($modules) as $dir) {
        if (is_dir($dir . '/backend/http')) {
            $routes->import($dir . '/backend/http/', 'attribute');
        }
    }
};
