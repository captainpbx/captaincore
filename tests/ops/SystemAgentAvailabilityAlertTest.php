<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Ops;

use CaptainPbx\CaptainCore\Database\Repository\RecordsFactory;
use CaptainPbx\CaptainCore\Database\Schema\Blueprint;
use CaptainPbx\CaptainCore\Database\TableKind;
use CaptainPbx\CaptainCore\Mail\NullMailer;
use CaptainPbx\CaptainCore\Notification\NotificationCenter;
use CaptainPbx\CaptainCore\Ops\NullSystemAgent;
use CaptainPbx\CaptainCore\Ops\SystemAgent;
use CaptainPbx\CaptainCore\Ops\SystemAgentAvailabilityAlert;
use CaptainPbx\CaptainCore\Ops\SystemAgentResult;
use CaptainPbx\Tests\Database\Support\Harness;
use CaptainPbx\Tests\Database\Support\RecordingAuditHook;
use PHPUnit\Framework\TestCase;

final class SystemAgentAvailabilityAlertTest extends TestCase
{
    public function testUnavailableInProdPublishesPlatformAlert(): void
    {
        $center = $this->center();
        $alert = new SystemAgentAvailabilityAlert(new NullSystemAgent(), $center, 'prod');
        $alert->sync();

        $rows = $center->listForWorkspace(null, null, 20);
        self::assertCount(1, $rows);
        self::assertSame('Host operations unavailable', $rows[0]['title'] ?? null);
        self::assertSame('critical', $rows[0]['severity'] ?? null);
        self::assertSame(SystemAgentAvailabilityAlert::DEDUPE_KEY, $rows[0]['dedupe_key'] ?? null);
        self::assertNull($rows[0]['subject_tenant_id'] ?? null);
        self::assertStringContainsString('Captain Bridge', (string) ($rows[0]['body'] ?? ''));
        self::assertStringContainsString('HTTPS certificates', (string) ($rows[0]['body'] ?? ''));
        self::assertSame('/captain-system', $rows[0]['href'] ?? null);
        self::assertSame('Open Captain Bridge', $rows[0]['action'] ?? null);

        $alert->sync();
        self::assertCount(1, $center->listForWorkspace(null, null, 20));
    }

    public function testAvailableDismissesAlert(): void
    {
        $center = $this->center();
        $down = new SystemAgentAvailabilityAlert(new NullSystemAgent(), $center, 'prod');
        $down->sync();
        self::assertCount(1, $center->listForWorkspace(null, null, 20));

        $up = new SystemAgentAvailabilityAlert($this->availableAgent(), $center, 'prod');
        $up->sync();
        self::assertCount(0, $center->listForWorkspace(null, null, 20));
    }

    public function testTestEnvironmentDoesNotPublish(): void
    {
        $center = $this->center();
        $alert = new SystemAgentAvailabilityAlert(new NullSystemAgent(), $center, 'test');
        $alert->sync();
        self::assertCount(0, $center->listForWorkspace(null, null, 20));
    }

    private function center(): NotificationCenter
    {
        $harness = Harness::sqlite(false);
        $harness->schema->create('captaincore_notifications', TableKind::SYSTEM, function (Blueprint $table): void {
            $table->ulid('recipient_user_id')->nullable();
            $table->ulid('subject_tenant_id')->nullable();
            $table->string('severity', 16);
            $table->string('category', 64);
            $table->string('title', 200);
            $table->text('body');
            $table->string('source_module', 64)->nullable();
            $table->string('dedupe_key', 190)->nullable();
            $table->datetime('read_at')->nullable();
            $table->datetime('dismissed_at')->nullable();
            $table->datetime('email_sent_at')->nullable();
            $table->json('meta_json')->nullable();
        });

        $factory = new RecordsFactory($harness->connection, new RecordingAuditHook(), $harness->clock);

        return new NotificationCenter($factory, $harness->clock, new NullMailer());
    }

    private function availableAgent(): SystemAgent
    {
        return new class implements SystemAgent {
            public function available(): bool
            {
                return true;
            }

            public function call(string $verb, array $args = []): SystemAgentResult
            {
                return new SystemAgentResult(true, 'ok');
            }
        };
    }
}
