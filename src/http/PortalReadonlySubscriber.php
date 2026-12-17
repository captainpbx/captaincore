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

/**
 * On a public demo only platform administrators may change anything. Everyone
 * else is view-only, also when a portal sign-in is used on the admin side.
 */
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
        if (!$event->isMainRequest() || !$this->portalReadonly->enabled()) {
            return;
        }
        $request = $event->getRequest();
        $path = $request->getPathInfo();
        if (!str_starts_with($path, '/api/v1/')) {
            return;
        }
        try {
            $identity = $this->session->identity();
        } catch (\Throwable) {
            return;
        }
        if ($identity === null || ($identity->isPlatformAdmin && !$this->portalReadonly->active())) {
            return;
        }
        if (!PortalReadonlyGuard::allows($request->getMethod(), $path)) {
            throw new AccessDeniedException('portal.readonly');
        }
    }
}
