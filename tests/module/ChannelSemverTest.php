<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Module;

use CaptainPbx\CaptainCore\Module\Channel\ChannelIndex;
use CaptainPbx\CaptainCore\Module\Channel\Semver;
use PHPUnit\Framework\TestCase;

final class ChannelSemverTest extends TestCase
{
    public function testCompare(): void
    {
        self::assertTrue(Semver::greaterThan('1.2.0', '1.1.9'));
        self::assertFalse(Semver::greaterThan('1.0.0', '1.0.0'));
        self::assertTrue(Semver::greaterThan('1.0.0', '1.0.0-beta'));
        self::assertSame('1.0.0', Semver::normalize('v1.0.0'));
        self::assertSame('1.0.2', Semver::bump('1.0.1', 'patch'));
        self::assertSame('1.1.0', Semver::bump('1.0.9', 'minor'));
        self::assertSame('2.0.0', Semver::bump('1.9.9', 'major'));
        self::assertSame('1.0.1', Semver::bump('1.0.0-beta', 'patch'));
    }

    public function testIndexCurrentAndPrevious(): void
    {
        $index = ChannelIndex::fromJson(json_encode([
            'schema_version' => 1,
            'published_at' => '2026-09-24T00:00:00Z',
            'modules' => [
                'ringgroups' => [
                    'current' => [
                        'version' => '1.3.0',
                        'url' => 'file:///tmp/ringgroups-1.3.0.tar.gz',
                        'sha256' => 'abc',
                        'sig' => 'def',
                        'changelog' => ['summary' => 'Member picker'],
                    ],
                    'previous' => [
                        'version' => '1.2.0',
                        'url' => 'file:///tmp/ringgroups-1.2.0.tar.gz',
                        'sha256' => 'aaa',
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR));
        self::assertSame('1.3.0', $index->current('ringgroups')?->version);
        self::assertSame('1.2.0', $index->previous('ringgroups')?->version);
        self::assertNull($index->current('missing'));
    }
}
