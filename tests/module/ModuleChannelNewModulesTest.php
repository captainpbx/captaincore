<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Module;

use CaptainPbx\CaptainCore\Database\Repository\RecordsFactory;
use CaptainPbx\CaptainCore\Module\Channel\ChannelStore;
use CaptainPbx\CaptainCore\Module\ModuleManager;
use CaptainPbx\Tests\Support\ApiTestCase;

final class ModuleChannelNewModulesTest extends ApiTestCase
{
    private string $dataDir = '';
    private string|false $previous = false;

    protected function setUp(): void
    {
        $this->previous = getenv('CAPTAIN_DATADIR');
        $this->dataDir = sys_get_temp_dir() . '/captain-channel-test-' . bin2hex(random_bytes(4));
        putenv('CAPTAIN_DATADIR=' . $this->dataDir);
        $_ENV['CAPTAIN_DATADIR'] = $_SERVER['CAPTAIN_DATADIR'] = $this->dataDir;
        parent::setUp();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        putenv($this->previous === false ? 'CAPTAIN_DATADIR' : 'CAPTAIN_DATADIR=' . $this->previous);
        unset($_ENV['CAPTAIN_DATADIR'], $_SERVER['CAPTAIN_DATADIR']);
        exec('rm -rf ' . escapeshellarg($this->dataDir));
    }

    /** @param array<string, mixed> $entry */
    private function entry(string $version, string $minCore, array $entry = []): array
    {
        return ['current' => $entry + [
            'version' => $version, 'url' => 'https://example.invalid/x.tar.gz', 'sha256' => str_repeat('a', 64), 'sig' => '',
            'min_core_version' => $minCore, 'min_agent_version' => '1.0.0', 'changelog' => ['summary' => 'First release.'],
        ], 'previous' => null];
    }

    public function testUpdateCenterListsChannelModulesThatAreNotOnTheAppliance(): void
    {
        $store = static::getContainer()->get(ChannelStore::class);
        @mkdir(dirname($store->cachedIndexPath()), 0775, true);
        file_put_contents($store->cachedIndexPath(), json_encode(['schema_version' => 1, 'published_at' => 'now', 'modules' => [
            // Already on the appliance: not "new".
            'paging' => $this->entry('9.0.0', '1.0.0'),
            'demo-ready' => $this->entry('0.1.0', '1.0.0', ['name' => 'Demo Ready', 'description' => 'Installable demo.', 'depends' => ['tenants']]),
            'demo-later' => $this->entry('0.2.0', '9.9.9', ['name' => 'Demo Later']),
            'demo-deps' => $this->entry('0.3.0', '1.0.0', ['name' => 'Demo Deps', 'depends' => ['not-here']]),
        ]], JSON_THROW_ON_ERROR));

        $this->createPlatformAdmin();
        $this->login('admin', 'correct-horse-battery');
        $res = $this->api('GET', '/api/v1/system/modules');
        self::assertResponseIsSuccessful();
        $new = array_column($res['new_modules'], null, 'id');
        $ids = array_keys($new);
        sort($ids);
        self::assertSame(['demo-deps', 'demo-later', 'demo-ready'], $ids);
        self::assertArrayNotHasKey('paging', $new);

        self::assertTrue($new['demo-ready']['can_install']);
        self::assertSame('Demo Ready', $new['demo-ready']['name']);
        self::assertSame('Installable demo.', $new['demo-ready']['description']);
        self::assertFalse($new['demo-later']['can_install']);
        self::assertSame('core_too_old', $new['demo-later']['blocked_reason']);
        self::assertSame('missing_dependencies', $new['demo-deps']['blocked_reason']);
        self::assertSame(['not-here'], $new['demo-deps']['missing_dependencies']);

        // The test environment never downloads or applies packages.
        $csrf = $this->csrfToken();
        $this->api('POST', '/api/v1/system/modules/demo-ready/channel/install', [], [], $csrf);
        self::assertResponseStatusCodeSame(409);
    }

    public function testInstallingAModuleGrantsItsPermissionsToBuiltInRoles(): void
    {
        $modules = static::getContainer()->get(ModuleManager::class);
        $factory = static::getContainer()->get(RecordsFactory::class);
        $roles = $factory->global('users_roles');
        $perms = $factory->global('users_role_permissions');
        $this->createPlatformAdmin();
        // Make sure the built-in roles exist, then take the module away again.
        $this->login('admin', 'correct-horse-battery');
        $this->api('GET', '/api/v1/roles');
        // Modules that depend on Paging must go first (Captain Code uses page groups).
        foreach (['captaincode'] as $dependent) {
            if ($modules->isEnabled($dependent)) {
                $modules->uninstall($dependent);
            }
        }
        $modules->uninstall('paging');
        $admin = $roles->where(['key' => 'tenant_admin'])[0];
        foreach ($perms->where(['role_id' => (string) $admin['id']]) as $row) {
            if (str_starts_with((string) $row['permission'], 'paging.')) {
                $perms->forceDelete((string) $row['id']);
            }
        }
        self::assertSame([], array_filter(array_column($perms->where(['role_id' => (string) $admin['id']]), 'permission'), static fn (string $p): bool => str_starts_with($p, 'paging.')));

        $modules->install('paging');
        $granted = array_column($perms->where(['role_id' => (string) $admin['id']]), 'permission');
        self::assertContains('paging.read', $granted);
        self::assertContains('paging.write', $granted);
        $readonly = $roles->where(['key' => 'tenant_readonly'])[0];
        self::assertContains('paging.read', array_column($perms->where(['role_id' => (string) $readonly['id']]), 'permission'));
    }
}
