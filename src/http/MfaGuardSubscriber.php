<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Http;

use CaptainPbx\CaptainCore\Security\AuthenticationException;
use CaptainPbx\CaptainCore\Security\AuthSession;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Blocks API routes while the session MFA gate is pending or enroll-required.
 */
final class MfaGuardSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly AuthSession $session,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['onRequest', 2]];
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
        try {
            $identity = $this->session->identity();
        } catch (\Throwable) {
            return;
        }
        if ($identity === null) {
            return;
        }
        $state = $this->session->mfaState();
        if ($state === AuthSession::MFA_OK) {
            return;
        }
        if ($this->isAlwaysAllowed($path)) {
            return;
        }
        if ($state === AuthSession::MFA_PENDING && $this->isVerifyPath($path)) {
            return;
        }
        if ($state === AuthSession::MFA_ENROLL && $this->isEnrollPath($path)) {
            return;
        }

        throw new AuthenticationException(
            $state === AuthSession::MFA_ENROLL ? 'mfa_enroll_required' : 'mfa_required',
        );
    }

    private function isAlwaysAllowed(string $path): bool
    {
        if ($path === '/api/v1/auth/csrf'
            || $path === '/api/v1/auth/logout'
            || $path === '/api/v1/auth/me'
            || $path === '/api/v1/telemetry/snapshot'
            || str_starts_with($path, '/api/v1/auth/mfa/')
            || str_starts_with($path, '/api/v1/framework/')) {
            return true;
        }

        return false;
    }

    private function isVerifyPath(string $path): bool
    {
        return $path === '/api/v1/auth/mfa/verify'
            || str_starts_with($path, '/api/v1/auth/mfa/verify/');
    }

    private function isEnrollPath(string $path): bool
    {
        return str_starts_with($path, '/api/v1/auth/mfa/enroll');
    }
}
