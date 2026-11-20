<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Auth;

use CaptainPbx\CaptainCore\Security\PasswordHasher;
use PHPUnit\Framework\TestCase;

final class PasswordHasherTest extends TestCase
{
    public function testHashesWithArgon2id(): void
    {
        $hasher = new PasswordHasher(32, 1);
        $hash = $hasher->hash('correct-horse-battery');
        self::assertSame('argon2id', $hasher->algorithm());
        self::assertStringStartsWith('$argon2id$', $hash);
        self::assertTrue($hasher->verify('correct-horse-battery', $hash));
        self::assertFalse($hasher->verify('wrong', $hash));
        self::assertStringNotContainsString('correct-horse-battery', $hash);
    }
}
