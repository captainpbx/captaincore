<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Modules;

use CaptainPbx\CaptainCore\Database\Migration\MigrationRunner;
use CaptainPbx\CaptainCore\Database\Repository\RecordsFactory;
use CaptainPbx\Tests\Support\ApiTestCase;

final class ModuleManagerTest extends ApiTestCase
{
    public function testListInstallUpgradeDisableEnable(): void
    {
        $this->createPlatformAdmin();
        $login = $this->login('admin', 'correct-horse-battery');
        $csrf = (string) $login['csrf'];

        $list = $this->api('GET', '/api/v1/system/modules');
        self::assertCount(49, $list['modules']);
        $byId = [];
        foreach ($list['modules'] as $row) {
            $byId[$row['id']] = $row;
        }
        self::assertSame('installed', $byId['cdr']['status']);
        self::assertSame(0, $byId['cdr']['pending_migrations']);
        self::assertTrue($byId['core']['always_on']);
        self::assertTrue($byId['auth']['always_on']);
        self::assertTrue($byId['tenants']['always_on']);
        self::assertTrue($byId['users']['always_on']);
        self::assertTrue($byId['system']['always_on']);
        self::assertTrue($byId['systemwatch']['always_on']);
        self::assertTrue($byId['apitokens']['always_on']);
        self::assertTrue($byId['portal']['always_on']);
        self::assertTrue($byId['asterisk']['always_on']);
        self::assertTrue($byId['endpointwatch']['always_on']);
        self::assertTrue($byId['onboarding']['always_on']);
        self::assertFalse($byId['cdr']['always_on']);
        // preinstall: false keeps it off a fresh system until an admin installs it.
        self::assertSame('available', $byId['captainimport']['status']);
        self::assertTrue($byId['captainimport']['can_install']);

        $deny = $this->api('POST', '/api/v1/system/modules/core/disable', [], [], $csrf);
        self::assertSame('conflict', $deny['error'] ?? null);

        $denyTenants = $this->api('POST', '/api/v1/system/modules/tenants/disable', [], [], $csrf);
        self::assertSame('conflict', $denyTenants['error'] ?? null);

        $blocked = $this->api('POST', '/api/v1/system/modules/asterisk/disable', [], [], $csrf);
        self::assertSame('conflict', $blocked['error'] ?? null);

        $off = $this->api('POST', '/api/v1/system/modules/recordings/disable', [], [], $csrf);
        self::assertSame('disabled', $off['module']['status'] ?? null);

        $hidden = $this->api('GET', '/api/v1/recordings');
        self::assertSame(404, $this->client->getResponse()->getStatusCode());
        self::assertSame('not_found', $hidden['error'] ?? null);

        $nav = $this->api('GET', '/api/v1/captaincore/nav');
        $paths = array_map(static fn (array $item): string => (string) $item['path'], $nav['items']);
        self::assertNotContains('/recordings', $paths);

        $on = $this->api('POST', '/api/v1/system/modules/recordings/enable', [], [], $csrf);
        self::assertSame('installed', $on['module']['status'] ?? null);

        $up = $this->api('POST', '/api/v1/system/modules/recordings/upgrade', [], [], $csrf);
        self::assertSame(0, $up['applied']);

        $factory = static::getContainer()->get(RecordsFactory::class);
        $audit = $factory->system(MigrationRunner::MODULES_TABLE)->where(['module_id' => 'audit'])[0];
        $factory->system(MigrationRunner::MODULES_TABLE)->forceDelete((string) $audit['id']);

        $again = $this->api('GET', '/api/v1/system/modules');
        $auditRow = null;
        foreach ($again['modules'] as $row) {
            if ($row['id'] === 'audit') {
                $auditRow = $row;
            }
        }
        self::assertTrue($auditRow['can_install']);
        $installed = $this->api('POST', '/api/v1/system/modules/audit/install', [], [], $csrf);
        self::assertSame('installed', $installed['module']['status']);
        self::assertSame(0, $installed['applied']);

        $this->api('POST', '/api/v1/system/modules/logs/disable', [], [], $csrf);
        $this->api('POST', '/api/v1/system/modules/ringgroups/disable', [], [], $csrf);
        $this->api('POST', '/api/v1/system/modules/cdr/disable', [], [], $csrf);
        $this->api('POST', '/api/v1/system/modules/inbound/disable', [], [], $csrf);
        $this->api('POST', '/api/v1/system/modules/outbound/disable', [], [], $csrf);
        $this->api('POST', '/api/v1/system/modules/trunks/disable', [], [], $csrf);
        $this->api('POST', '/api/v1/system/modules/voicemail/disable', [], [], $csrf);
        $this->api('POST', '/api/v1/system/modules/recordings/disable', [], [], $csrf);
        $this->api('POST', '/api/v1/system/modules/sounds/disable', [], [], $csrf);
        $this->api('POST', '/api/v1/system/modules/moh/disable', [], [], $csrf);
        $this->api('POST', '/api/v1/system/modules/announcements/disable', [], [], $csrf);
        $this->api('POST', '/api/v1/system/modules/prompts/disable', [], [], $csrf);
        $this->api('POST', '/api/v1/system/modules/businesshours/disable', [], [], $csrf);
        $this->api('POST', '/api/v1/system/modules/ivr/disable', [], [], $csrf);
        $this->api('POST', '/api/v1/system/modules/devices/disable', [], [], $csrf);
        $this->api('POST', '/api/v1/system/modules/extensions/disable', [], [], $csrf);
        $asteriskStillOn = $this->api('POST', '/api/v1/system/modules/asterisk/disable', [], [], $csrf);
        self::assertSame('conflict', $asteriskStillOn['error'] ?? null);
        $this->api('POST', '/api/v1/system/modules/extensions/enable', [], [], $csrf);
        $this->api('POST', '/api/v1/system/modules/devices/enable', [], [], $csrf);
        $this->api('POST', '/api/v1/system/modules/ivr/enable', [], [], $csrf);
        $this->api('POST', '/api/v1/system/modules/businesshours/enable', [], [], $csrf);
        $this->api('POST', '/api/v1/system/modules/prompts/enable', [], [], $csrf);
        $this->api('POST', '/api/v1/system/modules/announcements/enable', [], [], $csrf);
        $this->api('POST', '/api/v1/system/modules/moh/enable', [], [], $csrf);
        $this->api('POST', '/api/v1/system/modules/sounds/enable', [], [], $csrf);
        $this->api('POST', '/api/v1/system/modules/recordings/enable', [], [], $csrf);
        $this->api('POST', '/api/v1/system/modules/voicemail/enable', [], [], $csrf);
        $this->api('POST', '/api/v1/system/modules/trunks/enable', [], [], $csrf);
        $this->api('POST', '/api/v1/system/modules/inbound/enable', [], [], $csrf);
        $this->api('POST', '/api/v1/system/modules/outbound/enable', [], [], $csrf);
        $this->api('POST', '/api/v1/system/modules/cdr/enable', [], [], $csrf);
        $this->api('POST', '/api/v1/system/modules/ringgroups/enable', [], [], $csrf);
        $this->api('POST', '/api/v1/system/modules/logs/enable', [], [], $csrf);

        $denyUninstall = $this->api('POST', '/api/v1/system/modules/core/uninstall', [], [], $csrf);
        self::assertSame('conflict', $denyUninstall['error'] ?? null);
        $blockedAst = $this->api('POST', '/api/v1/system/modules/asterisk/uninstall', [], [], $csrf);
        self::assertSame('conflict', $blockedAst['error'] ?? null);

        $gone = $this->api('POST', '/api/v1/system/modules/audit/uninstall', [], [], $csrf);
        self::assertSame('available', $gone['module']['status']);
        self::assertContains('audit_events', $gone['dropped']);
        self::assertTrue($gone['module']['can_install']);
        self::assertFalse(static::getContainer()->get(\CaptainPbx\CaptainCore\Database\Schema\Schema::class)->hasTable('audit_events'));
        $csrf = (string) $gone['csrf'];
        $back = $this->api('POST', '/api/v1/system/modules/audit/install', [], [], $csrf);
        self::assertSame('installed', $back['module']['status']);
        self::assertGreaterThanOrEqual(1, $back['applied']);
    }
}
