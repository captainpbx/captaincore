<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Integration;

use CaptainPbx\CaptainCore\Asterisk\FakeAmiClient;
use CaptainPbx\CaptainCore\Config\ConfigurationManager;
use CaptainPbx\CaptainCore\Events\CelRow;
use CaptainPbx\CaptainCore\Events\EventManager;
use CaptainPbx\CaptainCore\Events\InMemoryCelSource;
use CaptainPbx\Tests\Support\ApiTestCase;

final class TenantCallIsolationTest extends ApiTestCase
{
    public function testAliceCallsBobAndSecondTenant1001IsIsolated(): void
    {
        $this->createPlatformAdmin();
        $login = $this->login('admin', 'correct-horse-battery');
        $csrf = (string) $login['csrf'];

        $demo = $this->api('POST', '/api/v1/core/setup/demo', [], [], $csrf);
        self::assertTrue($demo['created']);
        $csrf = (string) $demo['csrf'];
        $tenantA = (string) $demo['tenant']['id'];

        $b = $this->api('POST', '/api/v1/tenants', ['name' => 'Other', 'slug' => 'other'], [], $csrf);
        $csrf = (string) $b['csrf'];
        $tenantB = (string) $b['tenant']['id'];
        $this->api('POST', '/api/v1/tenants/select', ['tenant_id' => $tenantB], [], $csrf);
        $csrf = json_decode((string) $this->client->getResponse()->getContent(), true)['csrf'];
        $this->api('POST', '/api/v1/extensions', ['number' => '1001', 'display_name' => 'Other Alice'], [], $csrf);
        $csrf = json_decode((string) $this->client->getResponse()->getContent(), true)['csrf'];
        $this->api('POST', '/api/v1/extensions', ['number' => '1002', 'display_name' => 'Other Bob'], [], $csrf);
        $csrf = json_decode((string) $this->client->getResponse()->getContent(), true)['csrf'];

        $this->api('POST', '/api/v1/asterisk/apply', [], [], $csrf);
        $dir = static::getContainer()->get(ConfigurationManager::class)->outputDirectory();
        $pjsip = (string) file_get_contents($dir . '/pjsip_captain.conf');
        self::assertStringContainsString('[1001@demo.sip.example.com]', $pjsip);
        self::assertStringContainsString('[1001@other.sip.example.com]', $pjsip);

        static::getContainer()->get(FakeAmiClient::class)->setRegistered('1001@demo.sip.example.com', true);
        static::getContainer()->get(FakeAmiClient::class)->setRegistered('1002@demo.sip.example.com', true);

        $source = static::getContainer()->get(InMemoryCelSource::class);
        $source->push(new CelRow(100, 'CHAN_START', 'call-a', 'call-a', '1001', '1002', 'PJSIP/1001@demo.sip.example.com', $tenantA, '2026-08-28 15:00:00', []));
        $source->push(new CelRow(101, 'ANSWER', 'call-a', 'call-a', '1001', '1002', 'PJSIP/1002@demo.sip.example.com', $tenantA, '2026-08-28 15:00:02', []));
        $source->push(new CelRow(102, 'HANGUP', 'call-a', 'call-a', '1001', '1002', 'PJSIP/1001@demo.sip.example.com', $tenantA, '2026-08-28 15:00:12', []));
        $source->push(new CelRow(103, 'CHAN_START', 'call-b', 'call-b', '1001', '1002', 'PJSIP/1001@other.sip.example.com', $tenantB, '2026-08-28 15:01:00', []));
        $source->push(new CelRow(104, 'HANGUP', 'call-b', 'call-b', '1001', '1002', 'PJSIP/1001@other.sip.example.com', $tenantB, '2026-08-28 15:01:05', []));
        static::getContainer()->get(EventManager::class)->runOnce();

        $this->api('POST', '/api/v1/tenants/select', ['tenant_id' => $tenantA], [], $csrf);
        $csrf = json_decode((string) $this->client->getResponse()->getContent(), true)['csrf'];
        $this->api('GET', '/api/v1/extensions/registrations');
        $cdrA = $this->api('GET', '/api/v1/cdr');
        self::assertCount(1, $cdrA['records']);
        self::assertSame('ANSWERED', $cdrA['records'][0]['disposition']);
        self::assertSame('1001', $cdrA['records'][0]['source']);
        self::assertSame('1002', $cdrA['records'][0]['destination']);

        $reportsA = $this->api('GET', '/api/v1/cdr/reports');
        self::assertSame(1, $reportsA['reports']['duration']['answered']);

        $this->api('POST', '/api/v1/tenants/select', ['tenant_id' => $tenantB], [], $csrf);
        $cdrB = $this->api('GET', '/api/v1/cdr');
        self::assertCount(1, $cdrB['records']);
        self::assertNotSame($cdrA['records'][0]['id'], $cdrB['records'][0]['id']);
        self::assertSame('NO ANSWER', $cdrB['records'][0]['disposition']);

        $audit = $this->api('GET', '/api/v1/audit');
        self::assertNotEmpty($audit['events']);

        $this->client->request('GET', '/api/v1/captaincore/status');
        self::assertNotEmpty($this->client->getResponse()->headers->get('X-Request-Id'));

        $alice = $this->login('alice', 'alice-password');
        self::assertResponseIsSuccessful();
        self::assertFalse($alice['user']['is_platform_admin']);
        $this->api('GET', '/api/v1/users', [], ['HTTP_X_CAPTAIN_TENANT' => $tenantB]);
        self::assertResponseStatusCodeSame(403);
    }
}
