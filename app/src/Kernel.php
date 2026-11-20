<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore;

use CaptainPbx\CaptainCore\DependencyInjection\TagModuleControllersPass;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Config\Resource\DirectoryResource;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

final class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    public function getProjectDir(): string
    {
        return dirname(__DIR__);
    }

    public function getCacheDir(): string
    {
        return dirname($this->getProjectDir()) . '/var/cache/' . $this->environment;
    }

    public function getLogDir(): string
    {
        return dirname($this->getProjectDir()) . '/var/log';
    }

    protected function build(ContainerBuilder $container): void
    {
        $root = dirname($this->getProjectDir());
        $container->addResource(new DirectoryResource($root . '/src'));
        $modules = function_exists('captain_modules_dir') ? captain_modules_dir() : (
            is_dir($root . '/modules') ? $root . '/modules' : dirname($root) . '/captainpbx-modules'
        );
        if (is_dir($modules)) {
            $container->addResource(new DirectoryResource($modules));
        }
        foreach (function_exists('captain_extra_module_roots') ? captain_extra_module_roots() : [] as $extra) {
            $container->addResource(new DirectoryResource($extra));
        }
        $container->addCompilerPass(new TagModuleControllersPass());
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $configDir = preg_replace('{/config$}', '/{config}', $this->getConfigDir());

        $container->import($configDir . '/{packages}/*.{php,yaml}');
        $container->import($configDir . '/{packages}/' . $this->environment . '/*.{php,yaml}');

        $container->import($this->getConfigDir() . '/services_modules.php');

        if (is_file($this->getConfigDir() . '/services.yaml')) {
            $container->import($configDir . '/services.yaml');
            $container->import($configDir . '/{services}_' . $this->environment . '.yaml');
        } else {
            $container->import($configDir . '/{services}.php');
            $container->import($configDir . '/{services}_' . $this->environment . '.php');
        }
    }
}
