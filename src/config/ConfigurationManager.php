<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Config;

/**
 * generate → validate → atomic replace. Never writes /etc/asterisk directly.
 */
final class ConfigurationManager
{
    /**
     * @param iterable<ConfigProvider> $providers
     * @param iterable<ConfigOverlay> $overlays
     */
    public function __construct(
        private readonly iterable $providers,
        private readonly string $outputDirectory,
        private readonly iterable $overlays = [],
    ) {
    }

    public function outputDirectory(): string
    {
        return $this->outputDirectory;
    }

    /**
     * @return list<ConfigFragment>
     */
    public function generate(): array
    {
        $fragments = $this->generateBase();
        $extra = [];
        foreach ($this->overlays as $overlay) {
            foreach ($overlay->overlay($fragments) as $fragment) {
                $extra[] = $fragment;
            }
        }

        return [...$fragments, ...$extra];
    }

    /**
     * Provider output only, without overlays.
     *
     * @return list<ConfigFragment>
     */
    public function generateBase(): array
    {
        $fragments = [];
        foreach ($this->providers as $provider) {
            foreach ($provider->fragments() as $fragment) {
                $fragments[] = $fragment;
            }
        }

        return $fragments;
    }

    /**
     * @param list<ConfigFragment> $fragments
     */
    public function validate(array $fragments): void
    {
        $names = [];
        foreach ($fragments as $fragment) {
            if (isset($names[$fragment->filename])) {
                throw new \RuntimeException('Duplicate generated file: ' . $fragment->filename);
            }
            $names[$fragment->filename] = true;
            if (trim($fragment->contents) === '') {
                throw new \RuntimeException('Empty generated file: ' . $fragment->filename);
            }
        }
    }

    /**
     * @return array{status: string, files: list<string>, directory: string}
     */
    public function apply(): array
    {
        $fragments = $this->generate();
        $this->validate($fragments);

        return $this->write($this->outputDirectory, $fragments);
    }

    /**
     * @param list<ConfigFragment> $fragments
     * @return array{status: string, files: list<string>, directory: string}
     */
    public function write(string $directory, array $fragments): array
    {
        $dir = rtrim($directory, '/');
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot create Asterisk generate dir');
        }
        $written = [];
        foreach ($fragments as $fragment) {
            $target = $dir . '/' . $fragment->filename;
            $folder = dirname($target);
            if (!is_dir($folder) && !mkdir($folder, 0755, true) && !is_dir($folder)) {
                throw new \RuntimeException('Cannot create ' . $folder);
            }
            $tmp = $target . '.tmp';
            if (file_put_contents($tmp, $fragment->contents) === false) {
                throw new \RuntimeException('Failed to write ' . $fragment->filename);
            }
            if (!rename($tmp, $target)) {
                throw new \RuntimeException('Failed to replace ' . $fragment->filename);
            }
            $written[] = $fragment->filename;
        }

        return [
            'status' => 'applied',
            'files' => $written,
            'directory' => $dir,
        ];
    }
}
