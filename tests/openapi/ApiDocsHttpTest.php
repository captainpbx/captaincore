<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\OpenApi;

use CaptainPbx\Tests\Support\ApiTestCase;

final class ApiDocsHttpTest extends ApiTestCase
{
    public function testBundleAndModuleDocsRequireAuthThenServe(): void
    {
        $this->client->request('GET', '/api/docs/openapi.json');
        self::assertResponseStatusCodeSame(401);

        $this->createPlatformAdmin();
        $this->login('admin', 'correct-horse-battery');

        $bundle = $this->api('GET', '/api/docs/openapi.json');
        self::assertResponseIsSuccessful();
        self::assertSame('3.1.0', $bundle['openapi'] ?? null);
        self::assertNotEmpty($bundle['paths'] ?? []);
        self::assertArrayHasKey('/api/v1/extensions', $bundle['paths']);
        self::assertArrayHasKey('/api/v1/businesshours/schedules', $bundle['paths']);

        $modules = $this->api('GET', '/api/docs/modules');
        self::assertResponseIsSuccessful();
        $ids = array_column($modules['modules'] ?? [], 'id');
        self::assertContains('extensions', $ids);
        self::assertContains('apitokens', $ids);
        self::assertContains('businesshours', $ids);
        self::assertContains('ringgroups', $ids);

        $ext = $this->api('GET', '/api/docs/extensions/openapi.json');
        self::assertResponseIsSuccessful();
        self::assertSame('extensions', $ext['info']['x-captain-module'] ?? null);
        self::assertNotEmpty($ext['paths'] ?? []);

        $rg = $this->api('GET', '/api/docs/ringgroups/openapi.json');
        self::assertResponseIsSuccessful();
        self::assertSame('ringgroups', $rg['info']['x-captain-module'] ?? null);
        self::assertArrayHasKey('/api/v1/ringgroups', $rg['paths'] ?? []);
        self::assertArrayHasKey('/api/v1/ringgroups/{id}', $rg['paths'] ?? []);
        self::assertArrayHasKey('get', $rg['paths']['/api/v1/ringgroups'] ?? []);
        self::assertArrayHasKey('post', $rg['paths']['/api/v1/ringgroups'] ?? []);
        self::assertArrayHasKey('get', $rg['paths']['/api/v1/ringgroups/{id}'] ?? []);
        self::assertArrayHasKey('patch', $rg['paths']['/api/v1/ringgroups/{id}'] ?? []);
        self::assertArrayHasKey('put', $rg['paths']['/api/v1/ringgroups/{id}'] ?? []);
        self::assertArrayHasKey('delete', $rg['paths']['/api/v1/ringgroups/{id}'] ?? []);

        $ivr = $this->api('GET', '/api/docs/ivr/openapi.json');
        self::assertResponseIsSuccessful();
        self::assertSame('ivr', $ivr['info']['x-captain-module'] ?? null);
        self::assertArrayHasKey('get', $ivr['paths']['/api/v1/ivr/flows'] ?? []);
        self::assertArrayHasKey('post', $ivr['paths']['/api/v1/ivr/flows'] ?? []);
        self::assertArrayHasKey('get', $ivr['paths']['/api/v1/ivr/flows/{id}'] ?? []);
        self::assertArrayHasKey('patch', $ivr['paths']['/api/v1/ivr/flows/{id}'] ?? []);
        self::assertArrayHasKey('put', $ivr['paths']['/api/v1/ivr/flows/{id}'] ?? []);
        self::assertArrayHasKey('delete', $ivr['paths']['/api/v1/ivr/flows/{id}'] ?? []);

        $this->client->request('GET', '/api/docs/extensions');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('text/html', (string) $this->client->getResponse()->headers->get('Content-Type'));
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('ax-docs-shell', $html);
        self::assertStringContainsString('api-reference', $html);
        self::assertStringContainsString('createApiReference', $html);
    }
}
