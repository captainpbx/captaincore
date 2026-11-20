<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Http;

use CaptainPbx\CaptainCore\Security\AuthSession;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class NavController
{
    public function __construct(
        private readonly NavBuilder $nav,
        private readonly AuthSession $session,
    ) {
    }

    #[Route('/api/v1/captaincore/nav', name: 'captaincore_nav', methods: ['GET'])]
    public function nav(): JsonResponse
    {
        return new JsonResponse($this->nav->build($this->session->requireIdentity()));
    }
}
