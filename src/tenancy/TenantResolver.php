<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Tenancy;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;
use CaptainPbx\CaptainCore\Database\Ulid;
use CaptainPbx\CaptainCore\Security\AccessDeniedException;
use CaptainPbx\CaptainCore\Security\Identity;
use Symfony\Component\HttpFoundation\Request;

/**
 * ADR-019: session-selected tenant, with optional X-Captain-Tenant header for one request.
 * Header wins when present. Missing selection is SYSTEM (platform). Fail closed on bad ids.
 */
final class TenantResolver
{
    public const HEADER = 'X-Captain-Tenant';
    public const STRATEGY = 'session_and_header';

    public function __construct(
        private readonly TenantSelection $selection,
        private readonly TenantAuthorization $authorization,
        private readonly TenantLookup $tenants,
    ) {
    }

    public function resolve(Request $request, ?Identity $identity): TenantContext
    {
        $candidate = $this->headerTenant($request) ?? $this->selection->selectedId();
        if ($candidate === null) {
            return TenantContext::system();
        }
        if ($identity === null) {
            return TenantContext::system();
        }
        if (!Ulid::isValid($candidate)) {
            throw new AccessDeniedException('tenants.read');
        }
        if (!$this->tenants->exists($candidate)) {
            throw TenantNotFoundException::forId($candidate);
        }
        $this->authorization->assertCanUseTenant($identity, $candidate);

        return TenantContext::forTenant($candidate);
    }

    private function headerTenant(Request $request): ?string
    {
        $header = $request->headers->get(self::HEADER);
        if (!is_string($header) || trim($header) === '') {
            return null;
        }

        return trim($header);
    }
}
