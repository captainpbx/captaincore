<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Ops;

use CaptainPbx\CaptainCore\Ops\OwnershipFixer;
use CaptainPbx\CaptainCore\Ops\StackOwnershipCatalog;
use PHPUnit\Framework\TestCase;

final class StackOwnershipCatalogTest extends TestCase
{
    public function testRejectsRootAndRelativePaths(): void
    {
        $catalog = new StackOwnershipCatalog();
        self::assertFalse($catalog->isSafePath('/'));
        self::assertFalse($catalog->isSafePath(''));
        self::assertFalse($catalog->isSafePath('opt/captain'));
        self::assertFalse($catalog->isSafePath('/opt/../etc'));
        self::assertTrue($catalog->isSafePath('/opt/captainpbx'));
        self::assertTrue($catalog->isSafePath('/var/log/asterisk'));
    }

    public function testRulesUseDistinctRuntimeUsers(): void
    {
        $catalog = new StackOwnershipCatalog();
        $users = [];
        foreach ($catalog->rules() as $rule) {
            $users[$rule['user']] = true;
            self::assertTrue($catalog->isSafePath($rule['path']));
        }
        self::assertArrayHasKey('captain', $users);
        self::assertArrayHasKey('asterisk', $users);
        self::assertArrayHasKey('www-data', $users);
    }

    public function testPlanSkipsMissingPathsAndNeverChownsSlash(): void
    {
        $root = sys_get_temp_dir() . '/captain-perms-' . bin2hex(random_bytes(4));
        mkdir($root . '/bin', 0755, true);
        putenv('CAPTAINCORE_ROOT=' . $root);
        try {
            $fixer = new OwnershipFixer(
                new StackOwnershipCatalog(),
                new \CaptainPbx\CaptainCore\Ops\ExternalCommandRunner(),
                new \CaptainPbx\CaptainCore\Media\TenantMediaPaths(),
            );
            $plan = $fixer->plan();
            $joined = array_map(static fn (array $argv): string => implode(' ', $argv), $plan);
            $blob = implode("\n", $joined);
            self::assertStringContainsString('chown -R captain:captain ' . $root, $blob);
            self::assertStringNotContainsString('chown -R captain:captain / ', $blob . ' ');
            self::assertDoesNotMatchRegularExpression('/chown -R .+\s\/$/', $blob);
        } finally {
            putenv('CAPTAINCORE_ROOT');
            @rmdir($root . '/bin');
            @rmdir($root);
        }
    }
}
