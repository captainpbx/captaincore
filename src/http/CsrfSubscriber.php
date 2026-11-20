<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Http;

use CaptainPbx\CaptainCore\Logging\AppLogger;
use CaptainPbx\CaptainCore\Security\CsrfTokenManager;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class CsrfSubscriber implements EventSubscriberInterface
{
    private const SAFE = ['GET', 'HEAD', 'OPTIONS'];

    public function __construct(
        private readonly CsrfTokenManager $csrf,
        private readonly AppLogger $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['onRequest', 8]];
    }

    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $request = $event->getRequest();
        if (in_array($request->getMethod(), self::SAFE, true)) {
            return;
        }
        if (!str_starts_with($request->getPathInfo(), '/api/')) {
            return;
        }
        // Machine JWT clients and refresh/revoke do not use SPA CSRF.
        if ($this->isBearer($request) || $this->isTokenExchange($request)) {
            return;
        }
        $token = $request->headers->get(CsrfTokenManager::HEADER);
        if (!is_string($token) || $token === '') {
            $token = $this->bodyToken($request);
        }
        try {
            $this->csrf->verify($token);
        } catch (\Throwable $e) {
            $this->logger->warning('auth', 'csrf.rejected', $e->getMessage(), [
                'path' => $request->getPathInfo(),
                'method' => $request->getMethod(),
            ]);
            throw $e;
        }
    }

    private function bodyToken(Request $request): ?string
    {
        try {
            $payload = $request->getContent() === '' ? [] : $request->toArray();
        } catch (\Throwable) {
            return null;
        }

        return isset($payload['csrf_token']) && is_string($payload['csrf_token'])
            ? $payload['csrf_token']
            : null;
    }

    private function isBearer(Request $request): bool
    {
        $header = $request->headers->get('Authorization');

        return is_string($header) && preg_match('/^Bearer\s+\S+/i', trim($header)) === 1;
    }

    private function isTokenExchange(Request $request): bool
    {
        $path = $request->getPathInfo();

        return $path === '/api/v1/auth/token/refresh' || $path === '/api/v1/auth/token/revoke';
    }
}
