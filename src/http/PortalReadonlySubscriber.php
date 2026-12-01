<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Http;

use CaptainPbx\CaptainCore\Security\AccessDeniedException;
use CaptainPbx\CaptainCore\Security\AuthSession;
use CaptainPbx\CaptainCore\Security\PortalReadonly;
use CaptainPbx\CaptainCore\Security\PortalReadonlyGuard;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class PortalReadonlySubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly AuthSession $session,
        private readonly PortalReadonly $portalReadonly,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['onRequest', 1]];
    }

    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest() || !$this->portalReadonly->active()) {
            return;
        }
        $request = $event->getRequest();
        $path = $request->getPathInfo();
        if (!str_starts_with($path, '/api/v1/')) {
            return;
        }
        try {
            if ($this->session->identity() === null) {
                return;
            }
        } catch (\Throwable) {
            return;
        }
        if (!PortalReadonlyGuard::allows($request->getMethod(), $path)) {
            throw new AccessDeniedException('portal.readonly');
        }
    }
}
