<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The running Captain Core version. Read from the VERSION file shipped with the code, so an appliance
 * updated by ISO or hot-patch reports the new version even if an old CAPTAIN_CORE_VERSION is still
 * set in its environment. The environment value is only a fallback when the file is missing.
 */
final class CoreVersion
{
    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
        #[Autowire('%env(CAPTAIN_CORE_VERSION)%')]
        private readonly string $fallback,
    ) {
    }

    public function get(): string
    {
        $file = $this->projectDir . '/VERSION';
        $v = is_file($file) ? trim((string) file_get_contents($file)) : '';

        return preg_match('/^\d+\.\d+\.\d+$/', $v) === 1 ? $v : (trim($this->fallback) !== '' ? trim($this->fallback) : '1.0.0');
    }
}
