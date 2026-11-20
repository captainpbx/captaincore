<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Modules;

use PHPUnit\Framework\TestCase;

/**
 * Captain Core never imports module classes. Feature modules never import sibling modules.
 * Core is the only composition root (demo wizard). SystemWatch widgets use the Captain Core port.
 */
final class ModuleBoundaryTest extends TestCase
{
    public function testCaptainCoreDoesNotImportModules(): void
    {
        foreach ($this->phpFiles(dirname(__DIR__, 2) . '/src') as $file) {
            self::assertDoesNotMatchRegularExpression(
                '/^use CaptainPbx\\\\Modules\\\\/m',
                (string) file_get_contents($file),
                $file . ' must not import a module class',
            );
        }
    }

    public function testOnlyCoreImportsOtherModules(): void
    {
        $root = function_exists('captain_modules_dir')
            ? captain_modules_dir()
            : dirname(__DIR__, 3) . '/captainpbx-modules';
        foreach (glob($root . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $name = basename($dir);
            if ($name === 'core') {
                continue;
            }
            $backend = $dir . '/backend';
            if (!is_dir($backend)) {
                continue;
            }
            foreach ($this->phpFiles($backend) as $file) {
                if (!preg_match_all('/^use CaptainPbx\\\\Modules\\\\([A-Za-z]+)\\\\/m', (string) file_get_contents($file), $matches)) {
                    continue;
                }
                foreach ($matches[1] as $imported) {
                    self::assertSame(
                        $name,
                        strtolower($imported),
                        $file . ' imported CaptainPbx\\Modules\\' . $imported . ' — talk to Captain Core interfaces, not sibling modules',
                    );
                }
            }
        }
    }

    /** @return list<string> */
    private function phpFiles(string $dir): array
    {
        $out = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $out[] = $file->getPathname();
            }
        }

        return $out;
    }
}
