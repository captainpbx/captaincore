<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security;

use CaptainPbx\CaptainCore\Database\Clock;
use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;
use CaptainPbx\CaptainCore\Tenancy\CurrentTenant;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class AuthSession
{
    public const SESSION_KEY = '_captain_identity';
    public const AUTHENTICATED_AT = '_captain_authenticated_at';
    public const LAST_SEEN_AT = '_captain_last_seen_at';
    public const MFA_STATE = '_captain_mfa_state';
    public const REQUEST_IDENTITY = 'captain.request_identity';
    public const REQUEST_API_TOKEN_TENANT = 'captain.api_token_tenant_id';

    /** Session MFA gate: ok | pending | enroll (null/absent = ok). */
    public const MFA_OK = 'ok';
    public const MFA_PENDING = 'pending';
    public const MFA_ENROLL = 'enroll';

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly Clock $clock,
        private readonly int $idleSeconds = 1800,
        private readonly int $absoluteSeconds = 43200,
    ) {
    }

    public function establish(Identity $identity): void
    {
        $session = $this->requestStack->getSession();
        if (!$session->isStarted()) {
            $session->start();
        }
        $session->migrate(true);
        $now = $this->clock->now()->getTimestamp();
        $session->set(self::SESSION_KEY, $identity->toArray());
        $session->set(self::AUTHENTICATED_AT, $now);
        $session->set(self::LAST_SEEN_AT, $now);
        $session->set(self::MFA_STATE, self::MFA_OK);
    }

    /**
     * Replace the bound identity without rotating the session cookie.
     * View / tenant switches must not migrate: in-flight SPA polls still send the
     * previous cookie, and a 401 there is treated as a logout.
     */
    public function rebind(Identity $identity): void
    {
        $session = $this->requestStack->getSession();
        if (!$session->isStarted()) {
            $session->start();
        }
        $session->set(self::SESSION_KEY, $identity->toArray());
        $session->set(self::LAST_SEEN_AT, $this->clock->now()->getTimestamp());
    }

    public function setMfaState(?string $state): void
    {
        $session = $this->requestStack->getSession();
        if (!$session->isStarted()) {
            $session->start();
        }
        if ($state === null || $state === '') {
            $session->remove(self::MFA_STATE);

            return;
        }
        if (!in_array($state, [self::MFA_OK, self::MFA_PENDING, self::MFA_ENROLL], true)) {
            throw new AuthenticationException('Invalid MFA state');
        }
        $session->set(self::MFA_STATE, $state);
    }

    public function mfaState(): string
    {
        $session = $this->requestStack->getSession();
        if (!$session->isStarted()) {
            $session->start();
        }
        $state = $session->get(self::MFA_STATE);
        if ($state === null || $state === '') {
            return self::MFA_OK;
        }

        return is_string($state) ? $state : self::MFA_OK;
    }

    /** Request-scoped principal (Bearer API token / job worker) - does not touch the PHP session. */
    public function establishRequest(Identity $identity, ?string $tenantId = null): void
    {
        $request = $this->requestStack->getCurrentRequest();
        if ($request === null) {
            $request = Request::create('/');
            $this->requestStack->push($request);
        }
        $request->attributes->set(self::REQUEST_IDENTITY, $identity);
        if ($tenantId !== null && $tenantId !== '') {
            $request->attributes->set(self::REQUEST_API_TOKEN_TENANT, $tenantId);
            $request->attributes->set(CurrentTenant::ATTRIBUTE, TenantContext::forTenant($tenantId));
        }
    }

    public function identity(): ?Identity
    {
        $request = $this->requestStack->getCurrentRequest();
        if ($request !== null) {
            $requestIdentity = $request->attributes->get(self::REQUEST_IDENTITY);
            if ($requestIdentity instanceof Identity) {
                return $requestIdentity;
            }
        }
        $session = $this->requestStack->getSession();
        if (!$session->isStarted()) {
            $session->start();
        }
        $payload = $session->get(self::SESSION_KEY);
        if (!is_array($payload) || !isset($payload['id'], $payload['username'])) {
            return null;
        }
        $now = $this->clock->now()->getTimestamp();
        $authenticatedAt = (int) $session->get(self::AUTHENTICATED_AT, 0);
        $lastSeen = (int) $session->get(self::LAST_SEEN_AT, 0);
        if ($authenticatedAt > 0 && ($now - $authenticatedAt) > $this->absoluteSeconds) {
            $this->clear();

            return null;
        }
        if ($lastSeen > 0 && ($now - $lastSeen) > $this->idleSeconds) {
            $this->clear();

            return null;
        }
        $session->set(self::LAST_SEEN_AT, $now);
        $permissions = $payload['permissions'] ?? [];
        if (!is_array($permissions)) {
            $permissions = [];
        }

        return new Identity(
            (string) $payload['id'],
            (string) $payload['username'],
            isset($payload['email']) ? (string) $payload['email'] : null,
            (bool) ($payload['is_platform_admin'] ?? false),
            array_values(array_map(strval(...), $permissions)),
            (bool) ($payload['platform_readonly'] ?? false),
        );
    }

    public function requireIdentity(): Identity
    {
        $identity = $this->identity();
        if ($identity === null) {
            throw new AuthenticationException('Authentication required');
        }

        return $identity;
    }

    public function clear(): void
    {
        $session = $this->requestStack->getSession();
        if (!$session->isStarted()) {
            $session->start();
        }
        $session->remove(self::SESSION_KEY);
        $session->remove(self::AUTHENTICATED_AT);
        $session->remove(self::LAST_SEEN_AT);
        $session->remove(self::MFA_STATE);
        $session->invalidate();
    }
}
