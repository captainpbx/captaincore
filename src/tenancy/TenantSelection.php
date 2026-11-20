<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Tenancy;

use CaptainPbx\CaptainCore\Database\Ulid;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Session-selected customer tenant for platform administrators (and later tenant users).
 * Not a global mutable singleton - lives on the HTTP session.
 */
final class TenantSelection
{
    public const SESSION_KEY = '_captain_tenant_id';

    public function __construct(
        private readonly RequestStack $requestStack,
    ) {
    }

    public function select(?string $tenantId): void
    {
        $session = $this->requestStack->getSession();
        if (!$session->isStarted()) {
            $session->start();
        }
        if ($tenantId === null || $tenantId === '') {
            $session->remove(self::SESSION_KEY);

            return;
        }
        Ulid::assertValid($tenantId);
        $session->set(self::SESSION_KEY, $tenantId);
    }

    public function selectedId(): ?string
    {
        $request = $this->requestStack->getCurrentRequest();
        if ($request === null || !$request->hasSession()) {
            return null;
        }
        $session = $request->getSession();
        if (!$session->isStarted()) {
            $session->start();
        }
        $id = $session->get(self::SESSION_KEY);
        if (!is_string($id) || $id === '' || !Ulid::isValid($id)) {
            return null;
        }

        return $id;
    }
}
