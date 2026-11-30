<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Module\Channel;

use CaptainPbx\CaptainCore\Module\ModuleCatalog;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Build a signed module tarball and a two-version channel index in captainpbx-distro.
 */
final class ModulePackager
{
    /** @var list<string> */
    private const EXCLUDE_NAMES = [
        'node_modules',
        'tests',
        'docs',
        'README.md',
    ];

    private const PUBLIC_REPO = 'https://raw.githubusercontent.com/captainpbx/captainpbx-distro/master';

    public function __construct(
        private readonly ModuleCatalog $catalog,
        #[Autowire('%captain.modules_dir%')]
        private readonly string $modulesDirectory,
        #[Autowire('%env(CAPTAIN_RELEASE_DIR)%')]
        private readonly string $releaseDirectory,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function release(string $id, bool $bumpZero = true, string $bump = 'none'): array
    {
        $manifest = $this->catalog->get($id);
        if (!$manifest->implemented) {
            throw new RuntimeException('Refusing to package an unimplemented module: ' . $id);
        }
        $source = captain_module_dirs_in($this->modulesDirectory)[$id] ?? rtrim($this->modulesDirectory, '/') . '/' . $id;
        if (!is_dir($source) || !is_file($source . '/module.json')) {
            throw new RuntimeException('Module tree not found: ' . $source);
        }

        $version = Semver::normalize($manifest->version);
        if ($bumpZero && $version === '0.0.0') {
            $version = '1.0.0';
        }
        $version = $this->applyBump($id, $version, $bump);

        $this->ensureReleaseLayout();
        $keys = $this->ensureKeys();
        $stage = rtrim(sys_get_temp_dir(), '/') . '/captain-module-pack/' . $id;
        $this->wipeDir($stage);
        if (!@mkdir($stage, 0750, true) && !is_dir($stage)) {
            throw new RuntimeException('Cannot create pack stage: ' . $stage);
        }
        $this->copyTree($source, $stage);
        $requires = $this->writePackagedManifest($stage, $id, $version);
        $this->writeChangelog($stage, $id, $version, $manifest->description);
        $this->writeApplyStub($stage);

        $outName = $id . '-' . $version . '.tar.gz';
        $tarball = $this->releaseDirectory . '/out/' . $outName;
        $this->tar($stage, $tarball);
        $this->wipeDir($stage);

        $sha = ChannelSigner::sha256File($tarball);
        $bytes = file_get_contents($tarball);
        if ($bytes === false) {
            throw new RuntimeException('Unable to read packed tarball');
        }
        $sig = ChannelSigner::sign($bytes, $keys['secret']);
        file_put_contents($tarball . '.sha256', $sha . "  " . $outName . "\n");
        file_put_contents($tarball . '.sig', $sig . "\n");
        $packageUrl = self::PUBLIC_REPO . '/out/' . $outName;
        $changelogPath = $this->releaseDirectory . '/out/' . $id . '-' . $version . '.CHANGELOG.md';
        $changelog = $this->changelogPayload($changelogPath);
        $changelog['url'] = self::PUBLIC_REPO . '/out/' . $id . '-' . $version . '.CHANGELOG.md';
        $index = $this->updateIndex($id, [
            'version' => $version,
            'url' => $packageUrl,
            'sha256' => $sha,
            'sig' => $sig,
            // The index carries the same minimums as the packaged manifest, so an appliance refuses a
            // package its core cannot run before downloading it.
            'min_core_version' => $requires['min_core_version'],
            'min_agent_version' => $requires['min_agent_version'],
            'changelog' => $changelog,
            // Lets Update Center describe a module the appliance does not have yet.
            'name' => $manifest->name,
            'description' => $manifest->description,
            'depends' => $manifest->depends,
        ]);
        if ($version !== Semver::normalize($manifest->version)) {
            $this->writeSourceVersion($source, $version);
        }

        return [
            'id' => $id,
            'version' => $version,
            'tarball' => $tarball,
            'url' => $packageUrl,
            'sha256' => $sha,
            'index' => $this->releaseDirectory . '/channel/v1/index.json',
            'published_at' => $index->publishedAt,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function releaseImplemented(string $bump = 'none'): array
    {
        $out = [];
        foreach ($this->catalog->implemented() as $manifest) {
            $out[] = $this->release($manifest->id, true, $bump);
        }

        return $out;
    }

    private function applyBump(string $id, string $version, string $bump): string
    {
        $bump = strtolower(trim($bump));
        if ($bump === '' || $bump === 'none') {
            return $version;
        }
        $indexPath = $this->releaseDirectory . '/channel/v1/index.json';
        $published = '';
        if (is_file($indexPath)) {
            $published = Semver::normalize((string) (ChannelIndex::fromJson((string) file_get_contents($indexPath))->current($id)?->version ?? ''));
        }
        if ($published !== '' && Semver::greaterThan($version, $published)) {
            return $version;
        }
        $base = $published !== '' ? $published : $version;

        return Semver::bump($base, $bump);
    }

    /**
     * Change only the "version" value so the rest of module.json keeps its formatting.
     */
    private function writeSourceVersion(string $source, string $version): void
    {
        $path = $source . '/module.json';
        $raw = (string) file_get_contents($path);
        $next = preg_replace('/("version"\s*:\s*)"[^"]*"/', '${1}"' . $version . '"', $raw, 1, $count);
        if (!is_string($next) || $count !== 1) {
            throw new RuntimeException('No "version" field to update in ' . $path);
        }
        if (file_put_contents($path, $next) === false) {
            throw new RuntimeException('Cannot write ' . $path);
        }
    }

    private function ensureReleaseLayout(): void
    {
        foreach (['/out', '/channel/v1', '/keys'] as $rel) {
            $dir = $this->releaseDirectory . $rel;
            if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
                throw new RuntimeException('Cannot create ' . $dir);
            }
        }
    }

    /**
     * @return array{secret: string, public: string}
     */
    private function ensureKeys(): array
    {
        $secretPath = $this->releaseDirectory . '/keys/channel-v1.secret';
        $publicPath = $this->releaseDirectory . '/keys/channel-v1.pub';
        if (is_file($secretPath) && is_file($publicPath)) {
            return [
                'secret' => trim((string) file_get_contents($secretPath)),
                'public' => trim((string) file_get_contents($publicPath)),
            ];
        }
        if (is_file($publicPath) || is_file($secretPath)) {
            throw new RuntimeException(
                'Channel keypair is incomplete. Refusing to generate a new key (that would break appliances). Restore keys/channel-v1.secret next to channel-v1.pub.',
            );
        }
        $pair = ChannelSigner::generateKeypair();
        file_put_contents($secretPath, $pair['secret'] . "\n");
        @chmod($secretPath, 0600);
        file_put_contents($publicPath, $pair['public'] . "\n");

        return $pair;
    }

    /** @return array{min_core_version: string, min_agent_version: string} */
    private function writePackagedManifest(string $stage, string $id, string $version): array
    {
        $path = $stage . '/module.json';
        $data = json_decode((string) file_get_contents($path), true);
        if (!is_array($data)) {
            throw new RuntimeException('Invalid module.json in pack stage');
        }
        $data['id'] = $id;
        $data['version'] = $version;
        $data['min_core_version'] = (string) ($data['min_core_version'] ?? '1.0.0');
        $data['min_agent_version'] = (string) ($data['min_agent_version'] ?? '1.0.0');
        file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

        return ['min_core_version' => $data['min_core_version'], 'min_agent_version' => $data['min_agent_version']];
    }

    private function writeChangelog(string $stage, string $id, string $version, string $description): void
    {
        $existing = $stage . '/CHANGELOG.md';
        $sourceDoc = (captain_module_dirs_in($this->modulesDirectory)[$id] ?? rtrim($this->modulesDirectory, '/') . '/' . $id) . '/CHANGELOG.md';
        $body = is_file($existing)
            ? (string) file_get_contents($existing)
            : (is_file($sourceDoc) ? (string) file_get_contents($sourceDoc) : '');
        if (trim($body) === '') {
            $body = '# ' . $id . ' ' . $version . "\n\nInitial channel package.\n\n" . trim($description) . "\n";
            file_put_contents($existing, $body);
        }
        file_put_contents($this->releaseDirectory . '/out/' . $id . '-' . $version . '.CHANGELOG.md', $body);
    }

    private function writeApplyStub(string $stage): void
    {
        $path = $stage . '/apply.json';
        if (is_file($path)) {
            return;
        }
        file_put_contents($path, json_encode([
            'os' => [],
            'units' => [],
            'agent_binary' => false,
            'tables' => [],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    }

    /**
     * @param array<string, mixed> $current
     */
    private function updateIndex(string $id, array $current): ChannelIndex
    {
        $indexPath = $this->releaseDirectory . '/channel/v1/index.json';
        $existing = is_file($indexPath) ? ChannelIndex::fromJson((string) file_get_contents($indexPath)) : new ChannelIndex(1, '', []);
        $modules = $existing->modules;
        $previous = $modules[$id]['current'] ?? null;
        if ($previous !== null && $previous->version === (string) $current['version']) {
            $previous = $modules[$id]['previous'] ?? null;
        }
        $modules[$id] = [
            'current' => ChannelPackage::fromArray($id, $current),
            'previous' => $previous,
        ];
        $index = new ChannelIndex(1, gmdate('c'), $modules);
        file_put_contents($indexPath, json_encode($index->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

        return $index;
    }

    /**
     * @return array{summary: string, added: list<string>, fixed: list<string>, breaking: list<string>}
     */
    private function changelogPayload(string $path): array
    {
        $text = is_file($path) ? trim((string) file_get_contents($path)) : '';
        $lines = preg_split('/\R/', $text) ?: [];
        $summary = '';
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $summary = $line;
            break;
        }

        return [
            'summary' => $summary !== '' ? $summary : 'Channel package',
            'added' => [],
            'fixed' => [],
            'breaking' => [],
        ];
    }

    private function copyTree(string $from, string $to): void
    {
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($from, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );
        foreach ($it as $file) {
            $rel = substr($file->getPathname(), strlen($from) + 1);
            $parts = explode('/', str_replace('\\', '/', $rel));
            $skip = false;
            foreach ($parts as $segment) {
                if ($segment !== '' && str_starts_with($segment, '.')) {
                    $skip = true;
                    break;
                }
            }
            $top = $parts[0] ?? '';
            if ($skip || in_array($top, self::EXCLUDE_NAMES, true) || in_array(basename($rel), self::EXCLUDE_NAMES, true)) {
                continue;
            }
            $dest = $to . '/' . $rel;
            if ($file->isDir()) {
                if (!is_dir($dest)) {
                    mkdir($dest, 0755, true);
                }
                continue;
            }
            $dir = dirname($dest);
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            copy($file->getPathname(), $dest);
        }
    }

    private function tar(string $stage, string $tarball): void
    {
        if (is_file($tarball)) {
            unlink($tarball);
        }
        $proc = proc_open(
            ['tar', '-C', $stage, '-czf', $tarball, '.'],
            [2 => ['pipe', 'w']],
            $pipes,
        );
        if (!is_resource($proc)) {
            throw new RuntimeException('Unable to start tar');
        }
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $code = proc_close($proc);
        if ($code !== 0 || !is_file($tarball)) {
            throw new RuntimeException('tar failed: ' . trim((string) $err));
        }
    }

    private function wipeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($it as $file) {
            $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
        }
        @rmdir($dir);
    }
}
