<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Logging;

use CaptainPbx\CaptainCore\Logging\AppLogger;
use CaptainPbx\Tests\Support\ApiTestCase;

final class LoggingTest extends ApiTestCase
{
    public function testLoggerRedactsSecretsAndIncludesRequestId(): void
    {
        $this->createPlatformAdmin();
        $this->login('admin', 'correct-horse-battery');
        $path = '/tmp/captain-app-test.log';
        @unlink($path);
        static::getContainer()->get(AppLogger::class)->info('Extensions', 'extension.create', 'created', [
            'sip_secret' => 'should-not-appear',
            'number' => '1001',
        ]);
        $log = (string) file_get_contents($path);
        self::assertStringContainsString('extension.create', $log);
        self::assertStringContainsString('[redacted]', $log);
        self::assertStringNotContainsString('should-not-appear', $log);
        $this->client->request('GET', '/api/v1/captaincore/status');
        self::assertNotEmpty($this->client->getResponse()->headers->get('X-Request-Id'));
    }
}
