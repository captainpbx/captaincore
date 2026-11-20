<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Http;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Bind admin (`CAPTAINSESSID`) vs portal (`CAPTAINPORTAL`) before the session
 * starts so both can be signed in in the same browser.
 *
 * SessionListener attaches the session at priority 128. CSRF/auth read it later.
 */
final class SessionSurfaceSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => [
                ['pinPhpSessionName', 192],
                ['onRequest', 64],
            ],
        ];
    }

    public function pinPhpSessionName(RequestEvent $event): void
    {
        if (!$event->isMainRequest() || session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $current = (string) session_name();
        if ($current === '') {
            $current = SessionSurface::COOKIE_ADMIN;
        }
        session_name(SessionSurface::fromRequest($event->getRequest())->cookieName($current));
    }

    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $request = $event->getRequest();
        if (!$request->hasSession()) {
            return;
        }
        $this->bind($request->getSession(), $request);
    }

    private function bind(SessionInterface $session, Request $request): void
    {
        $name = SessionSurface::fromRequest($request)->cookieName($session->getName());
        if ($session->isStarted() && $session->getName() !== $name) {
            $session->save();
        }
        if ($session->isStarted()) {
            return;
        }
        $session->setName($name);
        // Empty id starts a new session for this surface - never reuse the other cookie's id.
        $session->setId((string) $request->cookies->get($name, ''));
    }
}
