<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\DataPack;

use CaptainPbx\CaptainCore\DataPack\PackSink;
use CaptainPbx\CaptainCore\DataPack\PackSource;
use PHPUnit\Framework\TestCase;

final class PackSinkSourceTest extends TestCase
{
    public function testRoundTripJson(): void
    {
        $root = sys_get_temp_dir() . '/captain-pack-' . bin2hex(random_bytes(4));
        $sink = new PackSink($root);
        $sink->writeJson('tables.json', ['ok' => true, 'n' => 2]);
        $source = new PackSource($root);
        self::assertTrue($source->exists('tables.json'));
        $data = $source->readJson('tables.json');
        self::assertIsArray($data);
        self::assertTrue($data['ok']);
        self::assertSame(2, $data['n']);
    }
}
