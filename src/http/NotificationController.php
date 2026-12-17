<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Http;

use CaptainPbx\CaptainCore\Notification\NotificationCenter;
use CaptainPbx\CaptainCore\Security\AuthSession;
use CaptainPbx\CaptainCore\Security\CsrfTokenManager;
use CaptainPbx\CaptainCore\Tenancy\CurrentTenant;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class NotificationController
{
    public function __construct(
        private readonly NotificationCenter $notifications,
        private readonly AuthSession $session,
        private readonly CsrfTokenManager $csrf,
        private readonly CurrentTenant $current,
    ) {
    }

    #[Route('/api/v1/captaincore/notifications', name: 'captaincore_notifications_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $identity = $this->session->requireIdentity();
        $unreadOnly = $request->query->getBoolean('unread');
        $limit = max(1, min(100, $request->query->getInt('limit', 40)));

        return new JsonResponse([
            'notifications' => $this->notifications->listForIdentity($identity, $this->tenantId(), $limit, $unreadOnly),
            'unread' => count($this->notifications->listForIdentity($identity, $this->tenantId(), 200, true)),
        ]);
    }

    #[Route('/api/v1/captaincore/notifications/unread-count', name: 'captaincore_notifications_unread', methods: ['GET'])]
    public function unreadCount(): JsonResponse
    {
        $identity = $this->session->requireIdentity();

        return new JsonResponse([
            'unread' => count($this->notifications->listForIdentity($identity, $this->tenantId(), 200, true)),
        ]);
    }

    #[Route('/api/v1/captaincore/notifications/dismiss-all', name: 'captaincore_notifications_dismiss_all', methods: ['POST'])]
    public function dismissAll(): JsonResponse
    {
        $identity = $this->session->requireIdentity();
        $count = $this->notifications->dismissAll($identity, $this->tenantId());

        return new JsonResponse(['ok' => true, 'dismissed' => $count, 'csrf' => $this->csrf->token()]);
    }

    #[Route('/api/v1/captaincore/notifications/{id}/read', name: 'captaincore_notifications_read', methods: ['POST'])]
    public function markRead(string $id): JsonResponse
    {
        $this->requireVisible($id);
        $this->notifications->markRead($id);

        return new JsonResponse(['ok' => true, 'csrf' => $this->csrf->token()]);
    }

    #[Route('/api/v1/captaincore/notifications/{id}/dismiss', name: 'captaincore_notifications_dismiss', methods: ['POST'])]
    public function dismiss(string $id): JsonResponse
    {
        $this->requireVisible($id);
        $this->notifications->dismiss($id);

        return new JsonResponse(['ok' => true, 'csrf' => $this->csrf->token()]);
    }

    /** A notification of another person or organization answers the same as one that does not exist. */
    private function requireVisible(string $id): void
    {
        $identity = $this->session->requireIdentity();
        if ($this->notifications->findForIdentity($identity, $this->tenantId(), $id) === null) {
            throw new NotFoundException('Notification not found.');
        }
    }

    private function tenantId(): ?string
    {
        return $this->current->context()->tenantIdOrNull();
    }
}
