<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Http;

use CaptainPbx\CaptainCore\Database\DatabaseStatus;
use CaptainPbx\CaptainCore\Module\ModuleLoader;
use CaptainPbx\CaptainCore\Platform;
use CaptainPbx\CaptainCore\Security\PasswordHasher;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class CaptainCoreStatusController
{
    public function __construct(
        private readonly Platform $platform,
        private readonly ModuleLoader $moduleLoader,
        private readonly DatabaseStatus $databaseStatus,
        private readonly PasswordHasher $passwordHasher,
    ) {
    }

    #[Route('/api/v1/captaincore/status', name: 'captaincore_status', methods: ['GET'])]
    public function status(): JsonResponse
    {
        $payload = StatusDocument::fromPlatform(
            $this->platform,
            $this->moduleLoader,
            $this->databaseStatus,
            $this->passwordHasher,
        )->toArray();

        return new JsonResponse($payload);
    }
}
