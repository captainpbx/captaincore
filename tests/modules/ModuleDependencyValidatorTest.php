<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Modules;

use CaptainPbx\CaptainCore\Module\ModuleDependencyValidator;
use CaptainPbx\CaptainCore\Module\ModuleManifest;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ModuleDependencyValidatorTest extends TestCase
{
    public function testCycleIsRejected(): void
    {
        $a = new ModuleManifest('a', 'A', '0', '', false, false, ['b'], [], '/api/v1/a', [], '/tmp/a');
        $b = new ModuleManifest('b', 'B', '0', '', false, false, ['a'], [], '/api/v1/b', [], '/tmp/b');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Circular module dependency');

        (new ModuleDependencyValidator())->validate([$a, $b]);
    }

    public function testMissingDependencyIsRejected(): void
    {
        $a = new ModuleManifest('a', 'A', '0', '', false, false, ['missing'], [], '/api/v1/a', [], '/tmp/a');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('missing module');

        (new ModuleDependencyValidator())->validate([$a]);
    }
}
