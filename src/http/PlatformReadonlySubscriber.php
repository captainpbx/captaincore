<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Http;

use CaptainPbx\CaptainCore\Security\AccessDeniedException;
use CaptainPbx\CaptainCore\Security\AuthSession;
use CaptainPbx\CaptainCore\Security\PlatformReadonlyGuard;
use CaptainPbx\CaptainCore\Security\PortalReadonly;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * View-only platform administrators may read. Changes, secret reveals, and
 * portal handoff are refused before a controller runs.
 */
final class PlatformReadonlySubscriber implements EventSubscriberInterface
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
        if (!$event->isMainRequest()) {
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
        if ($identity === null || !$identity->platformReadonly) {
            return;
        }
        $reveal = $request->query->get('reveal');
        $wantsReveal = $reveal === '1' || $reveal === 'true' || $reveal === true;
        if (!PlatformReadonlyGuard::allows($request->getMethod(), $path, $wantsReveal, $this->portalReadonly->enabled())) {
            throw new AccessDeniedException('platform.readonly');
        }
    }
}
