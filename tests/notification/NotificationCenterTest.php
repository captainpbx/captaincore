<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Notification;

use CaptainPbx\CaptainCore\Database\Repository\RecordsFactory;
use CaptainPbx\CaptainCore\Database\Schema\Blueprint;
use CaptainPbx\CaptainCore\Database\TableKind;
use CaptainPbx\CaptainCore\Mail\NullMailer;
use CaptainPbx\CaptainCore\Notification\NotificationCenter;
use CaptainPbx\CaptainCore\Notification\NotificationSeverity;
use CaptainPbx\CaptainCore\Security\Identity;
use CaptainPbx\Tests\Database\Support\Harness;
use CaptainPbx\Tests\Database\Support\RecordingAuditHook;
use PHPUnit\Framework\TestCase;

final class NotificationCenterTest extends TestCase
{
    public function testPublishListMarkReadAndDedupe(): void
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
        $center = new NotificationCenter($factory, $harness->clock, new NullMailer());

        $a = $center->publish(
            title: 'Disk high',
            body: 'Root volume 92%',
            severity: NotificationSeverity::Warning,
            category: 'capacity',
            dedupeKey: 'disk-root-92',
        );
        $b = $center->publish(
            title: 'Disk high again',
            body: 'should dedupe',
            severity: NotificationSeverity::Warning,
            dedupeKey: 'disk-root-92',
        );
        self::assertSame($a['id'], $b['id']);

        $list = $center->listForUser(null, 10);
        self::assertCount(1, $list);
        self::assertSame(1, $center->unreadCount(null));

        $center->markRead((string) $a['id']);
        self::assertSame(0, $center->unreadCount(null));
    }

    public function testListExposesSafeAppHrefFromMeta(): void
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
        $center = new NotificationCenter($factory, $harness->clock, new NullMailer());
        $center->publish(
            title: 'SIP firewall is blocking phones',
            body: 'Re-apply',
            severity: NotificationSeverity::Critical,
            meta: [
                'href' => '/captain-shield',
                'action' => 'Open Captain Shield',
            ],
        );
        $center->publish(
            title: 'Bad link',
            body: 'ignored',
            meta: ['href' => 'javascript:alert(1)', 'action' => 'Nope'],
        );

        $byTitle = [];
        foreach ($center->listForUser(null, 10) as $row) {
            $byTitle[(string) ($row['title'] ?? '')] = $row;
        }
        self::assertSame('/captain-shield', $byTitle['SIP firewall is blocking phones']['href'] ?? null);
        self::assertSame('Open Captain Shield', $byTitle['SIP firewall is blocking phones']['action'] ?? null);
        self::assertArrayNotHasKey('href', $byTitle['Bad link']);
    }

    public function testWorkspaceFiltersTenantAlerts(): void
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
        $center = new NotificationCenter($factory, $harness->clock, new NullMailer());

        $center->publish(title: 'Disk high', body: 'Root volume 92%', severity: NotificationSeverity::Warning);
        $center->publish(
            title: 'Acme trunk',
            body: 'down',
            severity: NotificationSeverity::Warning,
            subjectTenantId: '01TENANTACME0000000000000',
        );
        $center->publish(
            title: 'Globex trunk',
            body: 'down',
            severity: NotificationSeverity::Warning,
            subjectTenantId: '01TENANTGLOBEX00000000000',
        );

        $system = $center->listForWorkspace(null, null, 20);
        self::assertCount(1, $system);
        self::assertSame('Disk high', $system[0]['title']);

        $acme = $center->listForWorkspace(null, '01TENANTACME0000000000000', 20);
        $titles = array_map(static fn (array $row): string => (string) $row['title'], $acme);
        sort($titles);
        self::assertSame(['Acme trunk', 'Disk high'], $titles);
    }

    public function testStaffSeeAndClearOnlyTheirOwnOrganization(): void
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
        $center = new NotificationCenter($factory, $harness->clock, new NullMailer());

        $acme = '01TENANTACME0000000000000';
        $center->publish(title: 'Platform', body: 'x');
        $center->publish(title: 'Acme', body: 'x', subjectTenantId: $acme);
        $center->publish(title: 'Globex', body: 'x', subjectTenantId: '01TENANTGLOBEX00000000000');
        $center->publish(title: 'Mine', body: 'x', recipientUserId: 'staff');
        $center->publish(title: 'Private', body: 'x', recipientUserId: 'other');

        $titles = static function (Identity $who, ?string $tenantId) use ($center): array {
            $out = array_column($center->listForIdentity($who, $tenantId, 20), 'title');
            sort($out);

            return $out;
        };
        $staff = new Identity('staff', 'staff', null, false, []);
        $admin = new Identity('admin', 'admin', null, true, []);

        self::assertSame(['Acme', 'Mine'], $titles($staff, $acme));
        self::assertSame(['Mine'], $titles($staff, null));
        self::assertSame(['Acme', 'Globex', 'Platform'], $titles($admin, null));

        $ids = array_column($center->listForUser('other', 20), 'id', 'title');
        self::assertNotNull($center->findForIdentity($staff, $acme, (string) $ids['Acme']));
        self::assertNull($center->findForIdentity($staff, $acme, (string) $ids['Globex']));
        self::assertNull($center->findForIdentity($staff, $acme, (string) $ids['Platform']));
        self::assertNull($center->findForIdentity($admin, null, (string) $ids['Private']));

        self::assertSame(2, $center->dismissAll($staff, $acme));
        self::assertSame([], $titles($staff, $acme));
        self::assertSame(['Globex', 'Platform'], $titles($admin, null));
        self::assertSame(2, $center->dismissAll($admin, null));
        self::assertSame(['Private'], array_column($center->listForUser('other', 20), 'title'));
    }

    public function testDismissByDedupeKeyAllowsRepublish(): void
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
        $center = new NotificationCenter($factory, $harness->clock, new NullMailer());

        $a = $center->publish(
            title: 'AMI not connected',
            body: 'down',
            severity: NotificationSeverity::Critical,
            dedupeKey: 'asterisk.ami.not_connected',
        );
        self::assertSame(1, $center->dismissByDedupeKey('asterisk.ami.not_connected'));
        self::assertCount(0, $center->listForWorkspace(null, null, 20));

        $b = $center->publish(
            title: 'AMI not connected',
            body: 'still down',
            severity: NotificationSeverity::Critical,
            dedupeKey: 'asterisk.ami.not_connected',
        );
        self::assertSame($a['id'], $b['id']);
        self::assertNull($b['dismissed_at'] ?? null);
        self::assertSame('still down', $b['body']);
        self::assertCount(1, $center->listForWorkspace(null, null, 20));
    }
}
