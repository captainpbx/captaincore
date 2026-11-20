<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Database;

use CaptainPbx\CaptainCore\Database\Ulid;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class UlidTest extends TestCase
{
    public function testGenerateIsCrockfordChar26(): void
    {
        $id = Ulid::generate();
        self::assertSame(26, strlen($id));
        self::assertTrue(Ulid::isValid($id));
        self::assertNotSame($id, Ulid::generate());
    }

    public function testRejectsAutoIncrementShapedValues(): void
    {
        self::assertFalse(Ulid::isValid('1'));
        $this->expectException(InvalidArgumentException::class);
        Ulid::assertValid('1001');
    }
}
