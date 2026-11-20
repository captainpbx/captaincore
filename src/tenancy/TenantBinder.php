<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Tenancy;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;
use CaptainPbx\CaptainCore\Database\Ulid;
use CaptainPbx\CaptainCore\Security\AuthSession;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Binds TenantContext onto the request. After session (128), Bearer (10), and CSRF (8).
 */
final class TenantBinder implements EventSubscriberInterface
{
    public function __construct(
        private readonly TenantResolver $resolver,
        private readonly AuthSession $session,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['onRequest', 4]];
    }

    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $request = $event->getRequest();
        $apiTenant = $request->attributes->get(AuthSession::REQUEST_API_TOKEN_TENANT);
        if (is_string($apiTenant) && Ulid::isValid($apiTenant)) {
            // API tokens are fixed to one tenant - ignore X-Captain-Tenant overrides.
            $request->attributes->set(CurrentTenant::ATTRIBUTE, TenantContext::forTenant($apiTenant));

            return;
        }
        $identity = null;
        try {
            if ($request->hasSession()) {
                $identity = $this->session->identity();
            }
        } catch (\Throwable) {
            $identity = null;
        }
        $context = $this->resolver->resolve($request, $identity);
        $request->attributes->set(CurrentTenant::ATTRIBUTE, $context);
    }
}
