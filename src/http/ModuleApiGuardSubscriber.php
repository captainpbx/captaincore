<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Http;

use CaptainPbx\CaptainCore\Module\ModuleCatalog;
use CaptainPbx\CaptainCore\Module\ModuleManager;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Installed-and-enabled modules may serve their API prefix. Always-on: auth, core, system, framework.
 */
final class ModuleApiGuardSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly ModuleCatalog $catalog,
        private readonly ModuleManager $modules,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['onRequest', 3]];
    }

    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $path = $event->getRequest()->getPathInfo();
        if (!str_starts_with($path, '/api/v1/')) {
            return;
        }
        if (str_starts_with($path, '/api/v1/framework') || str_starts_with($path, '/api/v1/auth')) {
            return;
        }
        foreach ($this->catalog->all() as $manifest) {
            $prefix = rtrim($manifest->apiPrefix, '/');
            if ($prefix === '' || $prefix === '/api/v1') {
                continue;
            }
            if ($path !== $prefix && !str_starts_with($path, $prefix . '/')) {
                continue;
            }
            if (!$this->modules->isApiOpen($manifest->id)) {
                throw new NotFoundException('Module is not enabled: ' . $manifest->id);
            }

            return;
        }
    }
}
