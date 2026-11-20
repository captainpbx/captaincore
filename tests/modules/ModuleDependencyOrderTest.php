<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Modules;

use CaptainPbx\CaptainCore\Module\ModuleDependencyValidator;
use CaptainPbx\CaptainCore\Module\ModuleManifest;
use PHPUnit\Framework\TestCase;

final class ModuleDependencyOrderTest extends TestCase
{
    public function testSortedIdsPutsDependenciesFirst(): void
    {
        $core = new ModuleManifest('core', 'C', '0', '', false, true, [], [], '/api/v1/c', [], '/tmp/c');
        $auth = new ModuleManifest('auth', 'A', '0', '', false, true, ['core'], [], '/api/v1/a', [], '/tmp/a');

        $order = (new ModuleDependencyValidator())->sortedIds([$auth, $core]);
        self::assertSame(['core', 'auth'], $order);
    }
}
