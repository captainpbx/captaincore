<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Support;

use CaptainPbx\CaptainCore\Database\Migration\MigrationRunner;
use CaptainPbx\CaptainCore\Module\ModuleManager;
use CaptainPbx\Modules\Auth\Service\AuthService;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

abstract class ApiTestCase extends WebTestCase
{
    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
        $this->client->disableReboot();
        static::getContainer()->get(MigrationRunner::class)->migrate();
    }

    /** Install a module that a fresh system leaves out (preinstall: false), once per database. */
    protected function installModule(string $id): void
    {
        $modules = static::getContainer()->get(ModuleManager::class);
        if (!$modules->isEnabled($id)) {
            $modules->install($id);
        }
    }

    /**
     * @param array<string, string> $server
     */
    protected function csrfToken(string $surface = 'admin', array $server = []): string
    {
        if ($surface !== 'admin') {
            $server['HTTP_X_CAPTAIN_SURFACE'] = $surface;
        }
        $this->client->request('GET', '/api/v1/auth/csrf', [], [], $server);
        self::assertResponseIsSuccessful();
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsString($data['token'] ?? null);

        return $data['token'];
    }

    /**
     * @return array<string, mixed>
     */
    protected function login(string $login, string $password): array
    {
        $token = $this->csrfToken();
        $this->client->jsonRequest(
            'POST',
            '/api/v1/auth/login',
            [
                'login' => $login,
                'password' => $password,
                'csrf_token' => $token,
            ],
            ['HTTP_X_CSRF_TOKEN' => $token],
        );
        $body = json_decode((string) $this->client->getResponse()->getContent(), true);

        return is_array($body) ? $body : [];
    }

    /**
     * @param array<string, mixed> $json
     * @param array<string, string> $server
     * @return array<string, mixed>
     */
    protected function api(
        string $method,
        string $url,
        array $json = [],
        array $server = [],
        ?string $csrf = null,
        string $surface = 'admin',
    ): array {
        if ($csrf !== null) {
            $json['csrf_token'] = $csrf;
            $server['HTTP_X_CSRF_TOKEN'] = $csrf;
        }
        if ($surface !== 'admin') {
            $server['HTTP_X_CAPTAIN_SURFACE'] = $surface;
        }
        $this->client->jsonRequest($method, $url, $json, $server);
        $body = json_decode((string) $this->client->getResponse()->getContent(), true);

        return is_array($body) ? $body : [];
    }

    protected function createPlatformAdmin(string $username = 'admin', string $password = 'correct-horse-battery'): void
    {
        static::getContainer()->get(AuthService::class)->createPlatformAdmin(
            $username,
            $username . '@example.com',
            $password,
        );
    }
}
