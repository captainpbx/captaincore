<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\DependencyInjection;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/** Tag module HTTP controllers so action argument injection works. */
final class TagModuleControllersPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        foreach ($container->getDefinitions() as $id => $definition) {
            if (!is_string($id) || !preg_match('/^CaptainPbx\\\\Modules\\\\[^\\\\]+\\\\Http\\\\/', $id)) {
                continue;
            }
            $definition->addTag('controller.service_arguments');
            $definition->setPublic(true);
        }
    }
}
