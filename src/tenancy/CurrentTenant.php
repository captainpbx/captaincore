<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Tenancy;

use CaptainPbx\CaptainCore\Database\Exception\MissingTenantContextException;
use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Request-scoped tenant (or SYSTEM). CLI with no request is SYSTEM.
 */
final class CurrentTenant
{
    public const ATTRIBUTE = 'captain.tenant_context';

    public function __construct(
        private readonly RequestStack $requestStack,
    ) {
    }

    public function context(): TenantContext
    {
        $request = $this->requestStack->getCurrentRequest();
        if ($request === null) {
            return TenantContext::system();
        }
        $ctx = $request->attributes->get(self::ATTRIBUTE);
        if ($ctx instanceof TenantContext) {
            return $ctx;
        }

        return TenantContext::system();
    }

    public function requireTenant(): TenantContext
    {
        $ctx = $this->context();
        if (!$ctx->isTenant()) {
            throw MissingTenantContextException::forTable('tenant-required');
        }

        return $ctx;
    }

    /**
     * @return array{scope: 'system'|'tenant', tenant_id: ?string}
     */
    public function snapshot(): array
    {
        $ctx = $this->context();

        return [
            'scope' => $ctx->isSystem() ? 'system' : 'tenant',
            'tenant_id' => $ctx->tenantIdOrNull(),
        ];
    }
}
