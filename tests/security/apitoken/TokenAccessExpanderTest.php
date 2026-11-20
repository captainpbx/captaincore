<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Security\ApiToken;

use CaptainPbx\CaptainCore\Security\ApiToken\TokenAccessExpander;
use PHPUnit\Framework\TestCase;

final class TokenAccessExpanderTest extends TestCase
{
    public function testExpandWriteIncludesRead(): void
    {
        $exp = new TokenAccessExpander();
        $out = $exp->expand(['extensions' => 'write', 'cdr' => 'read']);
        self::assertSame(['extensions' => 'write', 'cdr' => 'read'], $out['access']);
        self::assertContains('extensions.read', $out['permissions']);
        self::assertContains('extensions.write', $out['permissions']);
        self::assertContains('cdr.read', $out['permissions']);
        self::assertContains('cdr.reports.read', $out['permissions']);
        self::assertStringContainsString('Extensions: Read and write', $exp->summary($out['access']));
    }

    public function testCeiling(): void
    {
        $exp = new TokenAccessExpander();
        $this->expectException(\CaptainPbx\CaptainCore\Database\Validation\ValidationException::class);
        $exp->assertWithinCeiling(
            ['extensions' => 'write'],
            ['extensions.read'],
        );
    }
}
