<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Destination;

use CaptainPbx\CaptainCore\Tenancy\CurrentTenant;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class DestinationController
{
    public function __construct(
        private readonly DestinationRegistry $registry,
        private readonly CurrentTenant $current,
    ) {
    }

    #[Route('/api/v1/destinations/catalog', name: 'captain_destinations_catalog', methods: ['GET'])]
    public function catalog(): JsonResponse
    {
        return new JsonResponse(['categories' => $this->registry->catalog($this->current->requireTenant())]);
    }
}
