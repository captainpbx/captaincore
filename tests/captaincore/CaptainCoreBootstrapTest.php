<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Framework;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class CaptainCoreBootstrapTest extends WebTestCase
{
    public function testKernelServesFrameworkStatus(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/v1/captaincore/status');

        self::assertResponseIsSuccessful();
        $response = $client->getResponse();
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        self::assertSame('DENY', $response->headers->get('X-Frame-Options'));

        $data = json_decode((string) $response->getContent(), true);
        self::assertIsArray($data);
        self::assertSame('CaptainPBX', $data['name']);
        self::assertSame('phase-16', $data['phase']);
        self::assertSame('ulid-char26', $data['database']['identifier']);
        self::assertSame('shared_schema_tenant_id', $data['database']['isolation']);
        self::assertTrue($data['database']['configured']);
        self::assertSame('sqlite', $data['database']['driver']);
        self::assertTrue($data['database']['connected']);
        self::assertSame('symfony', $data['php_foundation']);
        self::assertSame('captain', $data['runtime_user']);
        self::assertTrue($data['module_loading']);
        self::assertSame([
            'apitokens', 'asterisk', 'audit', 'auth', 'bulk', 'businesshours', 'callingpolicy', 'captainai', 'captaincode', 'captainconnect', 'captainforge', 'captainimport', 'captainremind', 'captainshield', 'captainsystem', 'cdr', 'certs', 'conferences', 'core', 'devices', 'directory', 'endpointwatch', 'extensions', 'featurecodes', 'groups', 'inbound', 'ivr', 'logs', 'moh', 'onboarding', 'outbound', 'paging', 'parking', 'portal', 'queuecommand', 'queuereports', 'queues', 'recordings', 'ringgroups', 'settings', 'sounds', 'system', 'systemwatch', 'tenants', 'trunks', 'users', 'vault', 'voicemail', 'webrtc',
        ], $data['modules_booted']);
        self::assertTrue($data['security']['csrf']);
        self::assertSame('argon2id', $data['security']['password_algo']);
        self::assertFalse($data['security']['sso_implemented']);
        self::assertSame('session_and_header', $data['tenancy']['resolver']);
        self::assertContains('core', $data['modules_discovered']);
        self::assertContains('extensions', $data['modules_discovered']);
        self::assertNotContains('ldap', $data['modules_discovered']);
        self::assertNotContains('sso', $data['modules_discovered']);
        self::assertNotContains('transcription', $data['modules_discovered']);
        self::assertContains('ivr', $data['modules_discovered']);
        self::assertContains('apitokens', $data['modules_discovered']);
        self::assertContains('logs', $data['modules_discovered']);
        self::assertContains('ringgroups', $data['modules_discovered']);
        self::assertContains('certs', $data['modules_discovered']);
        self::assertContains('webrtc', $data['modules_discovered']);
        self::assertContains('endpointwatch', $data['modules_discovered']);
        self::assertCount(50, $data['modules_discovered']);
    }
}
