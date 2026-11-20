<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security\ApiToken;

use CaptainPbx\CaptainCore\Database\Ulid;
use CaptainPbx\CaptainCore\Security\AuthenticationException;
use CaptainPbx\CaptainCore\Security\AuthSession;
use CaptainPbx\CaptainCore\Security\Identity;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Parses Authorization: Bearer JWT before CSRF (8) and TenantBinder (4).
 */
final class BearerAuthSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly JwtService $jwt,
        private readonly ApiTokenDirectory $tokens,
        private readonly AuthSession $session,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['onRequest', 10]];
    }

    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $request = $event->getRequest();
        $raw = $this->bearer($request);
        if ($raw === null) {
            return;
        }
        $claims = $this->jwt->parse($raw);
        $sub = (string) ($claims['sub'] ?? '');
        if (!str_starts_with($sub, 'api_token:')) {
            throw new AuthenticationException('Invalid access token subject');
        }
        $tokenId = substr($sub, strlen('api_token:'));
        if (!Ulid::isValid($tokenId)) {
            throw new AuthenticationException('Invalid access token subject');
        }
        $tid = (string) ($claims['tid'] ?? '');
        if (!Ulid::isValid($tid)) {
            throw new AuthenticationException('Invalid access token tenant');
        }
        $row = $this->tokens->findActive($tid, $tokenId);
        if ($row === null || (string) $row['tenant_id'] !== $tid) {
            throw new AuthenticationException('API token revoked or missing');
        }
        $perms = $claims['perms'] ?? $row['permissions'];
        if (!is_array($perms)) {
            $perms = [];
        }
        $perms = array_values(array_map(strval(...), $perms));
        $this->session->establishRequest(
            new Identity($sub, 'api-token:' . (string) $row['name'], null, false, $perms),
            $tid,
        );
        $this->tokens->touchLastUsed($tid, $tokenId);
    }

    private function bearer(Request $request): ?string
    {
        $header = $request->headers->get('Authorization');
        if (!is_string($header) || !preg_match('/^Bearer\s+(\S+)$/i', trim($header), $m)) {
            return null;
        }

        return $m[1];
    }
}
