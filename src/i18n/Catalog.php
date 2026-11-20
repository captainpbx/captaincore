<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\I18n;

use CaptainPbx\CaptainCore\Database\Repository\RecordsFactory;
use JsonException;

/**
 * Disk-backed UI catalogs. Re-reads when file mtimes change. Not Symfony warmup cache.
 */
final class Catalog
{
    /** @var array{hash: string, locales: list<array{id: string, name: string, native: string, dir: string}>, bundles: array<string, array<string, array<string, string>>>}|null */
    private ?array $cache = null;

    public function __construct(
        private readonly string $captaincoreI18nDir,
        private readonly string $modulesDirectory,
        private readonly RecordsFactory $factory,
        private readonly UiLocaleOverride $override,
    ) {
    }

    public function applianceLocale(): string
    {
        $row = $this->factory->system('settings_platform')->all()[0] ?? null;
        $language = is_string($row['language'] ?? null) && $row['language'] !== ''
            ? (string) $row['language']
            : 'en';

        return $this->isKnown($language) ? $language : 'en';
    }

    public function currentLocale(): string
    {
        $override = $this->override->locale();
        if (is_string($override) && $override !== '' && $this->isKnown($override)) {
            return $override;
        }

        return $this->applianceLocale();
    }

    public function usingUserOverride(): bool
    {
        $override = $this->override->locale();

        return is_string($override) && $override !== '' && $this->isKnown($override);
    }

    public function isKnown(string $locale): bool
    {
        foreach ($this->locales() as $row) {
            if ($row['id'] === $locale) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<array{id: string, name: string, native: string, dir: string}>
     */
    public function locales(): array
    {
        return $this->snapshot()['locales'];
    }

    /**
     * @return array<string, array<string, string>> namespace => key => value
     */
    public function catalogs(?string $locale = null): array
    {
        $locale ??= $this->currentLocale();
        $bundles = $this->snapshot()['bundles'];
        $out = [];
        foreach (array_keys($bundles) as $domain) {
            $out[$domain] = $this->merged($bundles, $domain, $locale);
        }

        return $out;
    }

    /**
     * @param array<string, scalar|null> $params
     */
    public function trans(string $key, array $params = [], string $domain = 'captaincore', ?string $locale = null): string
    {
        $locale ??= $this->currentLocale();
        $bundles = $this->snapshot()['bundles'];
        $value = $this->lookup($bundles, $domain, $locale, $key);
        if ($value === null) {
            return $key;
        }

        return $this->interpolate($value, $params);
    }

    public function dir(?string $locale = null): string
    {
        $locale ??= $this->currentLocale();
        foreach ($this->locales() as $row) {
            if ($row['id'] === $locale) {
                return $row['dir'];
            }
        }

        return 'ltr';
    }

    /**
     * @return array{hash: string, locales: list<array{id: string, name: string, native: string, dir: string}>, bundles: array<string, array<string, array<string, string>>>}
     */
    private function snapshot(): array
    {
        $files = $this->catalogFiles();
        $hash = $this->hash($files);
        if ($this->cache !== null && $this->cache['hash'] === $hash) {
            return $this->cache;
        }

        $meta = $this->loadMeta();
        $bundles = [];
        $ids = [];
        foreach ($files as $file) {
            $locale = basename($file, '.json');
            $domain = $this->domainForFile($file);
            if ($domain === null || !self::validId($locale)) {
                continue;
            }
            $ids[$locale] = true;
            $bundles[$domain][$locale] = $this->loadFlat($file);
        }

        $locales = [];
        $seen = [];
        foreach (array_keys($ids) as $id) {
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $row = $meta[$id] ?? [];
            $locales[] = [
                'id' => $id,
                'name' => is_string($row['name'] ?? null) && $row['name'] !== '' ? (string) $row['name'] : $id,
                'native' => is_string($row['native'] ?? null) && $row['native'] !== '' ? (string) $row['native'] : $id,
                'dir' => (($row['dir'] ?? 'ltr') === 'rtl') ? 'rtl' : 'ltr',
            ];
        }
        usort($locales, static fn (array $a, array $b): int => $a['id'] <=> $b['id']);

        $this->cache = [
            'hash' => $hash,
            'locales' => $locales,
            'bundles' => $bundles,
        ];

        return $this->cache;
    }

    /**
     * @param array<string, array<string, array<string, string>>> $bundles
     * @return array<string, string>
     */
    private function merged(array $bundles, string $domain, string $locale): array
    {
        $out = [];
        foreach (array_reverse($this->chain($locale)) as $step) {
            foreach ($bundles[$domain][$step] ?? [] as $key => $value) {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    /**
     * @param array<string, array<string, array<string, string>>> $bundles
     */
    private function lookup(array $bundles, string $domain, string $locale, string $key): ?string
    {
        foreach ($this->chain($locale) as $step) {
            $value = $bundles[$domain][$step][$key] ?? null;
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function chain(string $locale): array
    {
        $chain = [$locale];
        if (str_contains($locale, '-')) {
            $base = explode('-', $locale, 2)[0];
            if ($base !== $locale) {
                $chain[] = $base;
            }
        }
        if (!in_array('en', $chain, true)) {
            $chain[] = 'en';
        }

        return $chain;
    }

    /**
     * @return list<string>
     */
    private function catalogFiles(): array
    {
        $files = [];
        $root = rtrim($this->captaincoreI18nDir, '/');
        foreach (glob($root . '/*.json') ?: [] as $file) {
            if (basename($file) === 'locales.json') {
                continue;
            }
            $files[] = $file;
        }
        $moduleFiles = [];
        foreach (captain_module_dirs_in($this->modulesDirectory) as $dir) {
            $moduleFiles = [...$moduleFiles, ...(glob($dir . '/i18n/*.json') ?: [])];
        }
        foreach ($moduleFiles as $file) {
            if (basename($file) === 'locales.json') {
                continue;
            }
            $files[] = $file;
        }

        return $files;
    }

    private function domainForFile(string $file): ?string
    {
        $root = rtrim($this->captaincoreI18nDir, '/') . '/';
        if (str_starts_with($file, $root)) {
            return 'captaincore';
        }
        foreach (captain_module_dirs_in($this->modulesDirectory) as $id => $dir) {
            if (str_starts_with($file, $dir . '/')) {
                return $id;
            }
        }

        return null;
    }

    /**
     * @param list<string> $files
     */
    private function hash(array $files): string
    {
        $parts = [];
        foreach ($files as $file) {
            $mtime = @filemtime($file);
            $parts[] = $file . ':' . ($mtime === false ? '0' : (string) $mtime);
        }
        $parts[] = rtrim($this->captaincoreI18nDir, '/') . '/locales.json:' . (string) (@filemtime(rtrim($this->captaincoreI18nDir, '/') . '/locales.json') ?: 0);

        return hash('sha256', implode('|', $parts));
    }

    /**
     * @return array<string, array{name?: string, native?: string, dir?: string}>
     */
    private function loadMeta(): array
    {
        $path = rtrim($this->captaincoreI18nDir, '/') . '/locales.json';
        if (!is_file($path)) {
            return [];
        }
        try {
            $decoded = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }
        $rows = is_array($decoded['locales'] ?? null) ? $decoded['locales'] : [];
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !is_string($row['id'] ?? null) || $row['id'] === '') {
                continue;
            }
            $out[$row['id']] = $row;
        }

        return $out;
    }

    /**
     * @return array<string, string>
     */
    private function loadFlat(string $file): array
    {
        try {
            $decoded = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }
        if (!is_array($decoded)) {
            return [];
        }

        return $this->flatten($decoded);
    }

    /**
     * @param array<mixed> $data
     * @return array<string, string>
     */
    private function flatten(array $data, string $prefix = ''): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            if (!is_string($key) || $key === '') {
                continue;
            }
            $path = $prefix === '' ? $key : $prefix . '.' . $key;
            if (is_array($value)) {
                $out = [...$out, ...$this->flatten($value, $path)];
                continue;
            }
            if (is_string($value)) {
                $out[$path] = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }

        return $out;
    }

    /**
     * @param array<string, scalar|null> $params
     */
    private function interpolate(string $value, array $params): string
    {
        $replaced = preg_replace_callback(
            '/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/',
            static function (array $m) use ($params): string {
                $name = $m[1];
                if (!array_key_exists($name, $params) || $params[$name] === null) {
                    return $m[0];
                }

                return (string) $params[$name];
            },
            $value,
        );

        return is_string($replaced) ? $replaced : $value;
    }

    public static function validId(string $locale): bool
    {
        return preg_match('/^[a-z]{2}(?:-[A-Z]{2})?$/', $locale) === 1;
    }
}
