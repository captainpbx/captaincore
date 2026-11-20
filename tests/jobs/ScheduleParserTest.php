<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Jobs;

use CaptainPbx\CaptainCore\Jobs\ScheduleParser;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ScheduleParserTest extends TestCase
{
    public function testEveryMinutes(): void
    {
        $parser = new ScheduleParser();
        $from = new DateTimeImmutable('2026-09-02 10:00:00', new DateTimeZone('UTC'));
        self::assertSame(
            '2026-09-02 10:05:00',
            $parser->nextAfter('every:5m', $from)->format('Y-m-d H:i:s'),
        );
        self::assertSame(
            '2026-09-02 12:00:00',
            $parser->nextAfter('every:2h', $from)->format('Y-m-d H:i:s'),
        );
    }

    public function testDailyCron(): void
    {
        $parser = new ScheduleParser();
        $from = new DateTimeImmutable('2026-09-02 10:00:00', new DateTimeZone('UTC'));
        $next = $parser->nextAfter('0 3 * * *', $from);
        self::assertSame('2026-09-03 03:00:00', $next->format('Y-m-d H:i:s'));
    }

    public function testRejectsGarbage(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ScheduleParser())->nextAfter('not-a-schedule', new DateTimeImmutable('now', new DateTimeZone('UTC')));
    }
}
