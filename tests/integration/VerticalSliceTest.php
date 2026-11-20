<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Integration;

use CaptainPbx\CaptainCore\Asterisk\FakeAmiClient;
use CaptainPbx\CaptainCore\Config\ConfigurationManager;
use CaptainPbx\CaptainCore\Database\Audit\SecretRedactor;
use CaptainPbx\CaptainCore\Events\CelRow;
use CaptainPbx\CaptainCore\Events\EventManager;
use CaptainPbx\CaptainCore\Events\InMemoryCelSource;
use CaptainPbx\Tests\Support\ApiTestCase;

final class VerticalSliceTest extends ApiTestCase
{
    public function testAcmeAliceCallsBob(): void
    {
        $this->createPlatformAdmin();
        $login = $this->login('admin', 'correct-horse-battery');
        $csrf = (string) $login['csrf'];

        $tenant = $this->api('POST', '/api/v1/tenants', ['name' => 'Acme', 'slug' => 'acme'], [], $csrf);
        self::assertResponseStatusCodeSame(201);
        $csrf = (string) $tenant['csrf'];
        $tenantId = (string) $tenant['tenant']['id'];
        $this->api('POST', '/api/v1/tenants/select', ['tenant_id' => $tenantId], [], $csrf);
        $csrf = json_decode((string) $this->client->getResponse()->getContent(), true)['csrf'];

        $e1 = $this->api('POST', '/api/v1/extensions', [
            'number' => '1001',
            'display_name' => 'Alice',
            'username' => 'alice',
            'password' => 'alice-password',
        ], [], $csrf);
        self::assertSame(1, $e1['extension']['device_count']);
        self::assertNotSame($e1['extension']['user']['id'], $e1['extension']['id']);
        $csrf = (string) $e1['csrf'];
        $e2 = $this->api('POST', '/api/v1/extensions', [
            'number' => '1002',
            'display_name' => 'Bob',
            'username' => 'bob',
            'password' => 'bob-password',
        ], [], $csrf);
        $csrf = (string) $e2['csrf'];
        self::assertNotEmpty($e1['extension']['sip_secret']);

        $this->api('POST', '/api/v1/asterisk/apply', [], [], $csrf);
        $dir = static::getContainer()->get(ConfigurationManager::class)->outputDirectory();
        $pjsip = (string) file_get_contents($dir . '/pjsip_captain.conf');
        self::assertStringContainsString('[1001@acme.sip.example.com]', $pjsip);
        self::assertStringContainsString('[1002@acme.sip.example.com]', $pjsip);
        $dp = (string) file_get_contents($dir . '/extensions_captain.conf');
        self::assertStringContainsString('Set(CHANNEL(accountcode)=' . $tenantId . ')', $dp);

        static::getContainer()->get(FakeAmiClient::class)->setRegistered('1001@acme.sip.example.com', true);
        static::getContainer()->get(FakeAmiClient::class)->setRegistered('1002@acme.sip.example.com', true);
        $regs = $this->api('GET', '/api/v1/devices');
        $registered = array_column($regs['devices'], 'registered');
        self::assertContains(true, $registered);

        $source = static::getContainer()->get(InMemoryCelSource::class);
        $source->push(new CelRow(200, 'CHAN_START', 'slice', 'slice', '1001', '1002', 'PJSIP/1001@acme.sip.example.com', $tenantId, '2026-08-30 12:00:00', []));
        $source->push(new CelRow(201, 'ANSWER', 'slice', 'slice', '1001', '1002', 'PJSIP/1002@acme.sip.example.com', $tenantId, '2026-08-30 12:00:02', []));
        $source->push(new CelRow(202, 'HANGUP', 'slice', 'slice', '1001', '1002', 'PJSIP/1001@acme.sip.example.com', $tenantId, '2026-08-30 12:00:12', []));
        static::getContainer()->get(EventManager::class)->runOnce();

        $cdr = $this->api('GET', '/api/v1/cdr');
        self::assertCount(1, $cdr['records']);
        self::assertSame('1001', $cdr['records'][0]['source']);
        self::assertSame('1002', $cdr['records'][0]['destination']);
        self::assertSame('ANSWERED', $cdr['records'][0]['disposition']);

        $audit = $this->api('GET', '/api/v1/audit');
        self::assertNotEmpty($audit['events']);
        foreach ($audit['events'] as $event) {
            $blob = json_encode($event);
            self::assertIsString($blob);
            self::assertStringNotContainsString((string) $e1['extension']['sip_secret'], $blob);
        }
        self::assertSame('[redacted]', SecretRedactor::row(['sip_secret' => 'x'])['sip_secret']);
    }
}
