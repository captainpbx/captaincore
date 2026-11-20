<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Modules;

use PHPUnit\Framework\TestCase;

/** Application directories are lowercase so Linux CLI browsing stays predictable. */
final class DirectoryNamingTest extends TestCase
{
    public function testApplicationDirectoriesAreLowercase(): void
    {
        $root = dirname(__DIR__, 2);
        $skip = ['vendor', 'var', '.git', '.phpunit.cache', 'node_modules', 'MaxMind'];
        $bad = [];
        $trees = ['src', 'app', 'tests', 'frontend', 'database', 'jobs-worker'];
        $modules = function_exists('captain_modules_dir') ? captain_modules_dir() : dirname($root) . '/captainpbx-modules';
        foreach ($trees as $tree) {
            $this->assertLowercaseTree($root . '/' . $tree, $root, $skip, $bad);
        }
        $this->assertLowercaseTree($modules, dirname($modules), $skip, $bad);

        self::assertSame([], $bad, 'Directories must be lowercase: ' . implode(', ', $bad));
    }

    /**
     * @param list<string> $skip
     * @param list<string> $bad
     */
    private function assertLowercaseTree(string $base, string $trimRoot, array $skip, array &$bad): void
    {
        if (!is_dir($base)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );
        foreach ($it as $info) {
            if (!$info->isDir()) {
                continue;
            }
            $path = $info->getPathname();
            $parts = explode('/', $path);
            if (array_intersect($skip, $parts) !== []) {
                continue;
            }
            $name = $info->getFilename();
            if ($name !== strtolower($name)) {
                $bad[] = str_starts_with($path, $trimRoot . '/')
                    ? substr($path, strlen($trimRoot) + 1)
                    : $path;
            }
        }
    }
}
