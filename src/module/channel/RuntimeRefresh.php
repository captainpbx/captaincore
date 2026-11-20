<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Module\Channel;

use CaptainPbx\CaptainCore\Ops\SystemAgent;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * After a new module lands on disk the compiled container, PHP-FPM workers and the long-running
 * event ingest all still run without it. This clears the container cache and restarts them, but
 * only once the current response has been sent (the request itself still needs that cache).
 */
final class RuntimeRefresh implements EventSubscriberInterface
{
    private bool $pending = false;

    public function __construct(
        private readonly SystemAgent $agent,
        #[Autowire('%kernel.cache_dir%')]
        private readonly string $cacheDirectory,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::TERMINATE => ['run', -1024],
            ConsoleEvents::TERMINATE => ['run', -1024],
        ];
    }

    public function request(): void
    {
        $this->pending = true;
    }

    public function run(): void
    {
        if (!$this->pending) {
            return;
        }
        $this->pending = false;
        if ($this->cacheDirectory !== '' && is_dir($this->cacheDirectory)) {
            $stale = $this->cacheDirectory . '.stale-' . bin2hex(random_bytes(3));
            if (@rename($this->cacheDirectory, $stale)) {
                self::removeTree($stale);
            }
        }
        foreach ([['service.reload', 'php8.4-fpm'], ['service.restart', 'captain-events']] as [$verb, $unit]) {
            try {
                $this->agent->call($verb, ['unit' => $unit]);
            } catch (\Throwable) {
                // Best effort: the operator can restart from Captain Bridge.
            }
        }
    }

    private static function removeTree(string $dir): void
    {
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($dir);
    }
}
