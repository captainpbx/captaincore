<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Http;

use CaptainPbx\CaptainCore\Jobs\DueScanner;
use CaptainPbx\CaptainCore\Jobs\JobRepository;
use CaptainPbx\CaptainCore\Jobs\JobTypeCatalog;
use CaptainPbx\CaptainCore\Security\AuthSession;
use CaptainPbx\CaptainCore\Security\Authorizer;
use CaptainPbx\CaptainCore\Security\CsrfTokenManager;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class JobsController
{
    public function __construct(
        private readonly JobRepository $jobs,
        private readonly JobTypeCatalog $types,
        private readonly DueScanner $scanner,
        private readonly Authorizer $authorizer,
        private readonly AuthSession $session,
        private readonly CsrfTokenManager $csrf,
    ) {
    }

    #[Route('/api/v1/jobs', name: 'captain_jobs_index', methods: ['GET'])]
    public function index(): JsonResponse
    {
        $this->authorizer->authorize($this->session->requireIdentity(), 'settings.read');
        $schedules = [];
        foreach ($this->jobs->schedules()->all() as $row) {
            $last = $this->jobs->lastRunFor((string) $row['id']);
            $schedules[] = [
                'id' => $row['id'],
                'type_id' => $row['type_id'],
                'scope_key' => $row['scope_key'],
                'schedule' => $row['schedule'],
                'enabled' => ((int) ($row['enabled'] ?? 0)) === 1,
                'timeout_seconds' => (int) ($row['timeout_seconds'] ?? 0),
                'next_run_at' => $row['next_run_at'] ?? null,
                'last_run_at' => $row['last_run_at'] ?? null,
                'last_run' => $last === null ? null : [
                    'id' => $last['id'],
                    'status' => $last['status'],
                    'message' => $last['message'] ?? null,
                    'finished_at' => $last['finished_at'] ?? null,
                ],
            ];
        }
        $catalog = [];
        foreach ($this->types->all() as $type) {
            $catalog[] = [
                'id' => $type->id,
                'description' => $type->description,
                'timeout_seconds' => $type->timeoutSeconds,
                'auto_schedule' => $type->autoSchedule,
            ];
        }

        return new JsonResponse([
            'types' => $catalog,
            'schedules' => $schedules,
            'runs' => array_map(
                static fn (array $run): array => [
                    'id' => $run['id'],
                    'type_id' => $run['type_id'],
                    'status' => $run['status'],
                    'message' => $run['message'] ?? null,
                    'created_at' => $run['created_at'] ?? null,
                    'finished_at' => $run['finished_at'] ?? null,
                    'timeout_seconds' => (int) ($run['timeout_seconds'] ?? 0),
                ],
                $this->jobs->recentRuns(20),
            ),
        ]);
    }

    #[Route('/api/v1/jobs/scan', name: 'captain_jobs_scan', methods: ['POST'])]
    public function scan(): JsonResponse
    {
        $this->authorizer->authorize($this->session->requireIdentity(), 'settings.write');

        return new JsonResponse([
            'scan' => $this->scanner->scan(),
            'csrf' => $this->csrf->token(),
        ]);
    }
}
