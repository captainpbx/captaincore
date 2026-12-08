<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Importing;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;
use CaptainPbx\CaptainCore\Tenancy\CurrentTenant;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class TenantWork
{
    public function __construct(
        private readonly RequestStack $requests,
    ) {
    }

    /**
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    public function run(TenantContext $tenant, callable $fn): mixed
    {
        $this->assertImportingCaller();
        $current = $this->requests->getCurrentRequest();
        if ($current !== null) {
            $prev = $current->attributes->get(CurrentTenant::ATTRIBUTE);
            $current->attributes->set(CurrentTenant::ATTRIBUTE, $tenant);
            try {
                return $fn();
            } finally {
                if ($prev !== null) {
                    $current->attributes->set(CurrentTenant::ATTRIBUTE, $prev);
                } else {
                    $current->attributes->remove(CurrentTenant::ATTRIBUTE);
                }
            }
        }
        $req = Request::create('/');
        $req->attributes->set(CurrentTenant::ATTRIBUTE, $tenant);
        $this->requests->push($req);
        try {
            return $fn();
        } finally {
            $this->requests->pop();
        }
    }

    private function assertImportingCaller(): void
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 16) as $frame) {
            $class = (string) ($frame['class'] ?? '');
            if ($class === self::class || $class === '') {
                continue;
            }
            if (str_contains($class, '\\Importing\\')) {
                return;
            }
        }

        throw new \LogicException('TenantWork is only for Importing callers');
    }
}
