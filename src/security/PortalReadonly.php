<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security;

use CaptainPbx\CaptainCore\Http\SessionSurface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Public-demo appliances set CAPTAIN_PORTAL_READONLY=1 so portal sessions
 * can view and play media but cannot call, save, or delete.
 */
final class PortalReadonly
{
    public function __construct(
        private readonly RequestStack $requests,
        #[Autowire('%env(bool:CAPTAIN_PORTAL_READONLY)%')]
        private readonly bool $enabled = false,
    ) {
    }

    public function enabled(): bool
    {
        return $this->enabled;
    }

    public function active(): bool
    {
        if (!$this->enabled) {
            return false;
        }
        $request = $this->requests->getCurrentRequest();
        if ($request === null) {
            return false;
        }

        return SessionSurface::fromRequest($request) === SessionSurface::Portal;
    }

    /**
     * @param array<string, mixed> $user
     * @return array<string, mixed>
     */
    public function annotate(array $user): array
    {
        $user['portal_readonly'] = $this->active();

        return $user;
    }
}
