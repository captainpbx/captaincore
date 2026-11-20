<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Module\Channel;

use CaptainPbx\CaptainCore\Database\Audit\AuditEvent;
use CaptainPbx\CaptainCore\Database\Audit\AuditHook;
use CaptainPbx\CaptainCore\Database\TableKind;
use CaptainPbx\CaptainCore\Http\ConflictException;
use CaptainPbx\CaptainCore\Http\NotFoundException;
use CaptainPbx\CaptainCore\Logging\AppLogger;
use CaptainPbx\CaptainCore\Database\Migration\MigrationRunner;
use CaptainPbx\CaptainCore\Module\ModuleCatalog;
use CaptainPbx\CaptainCore\Module\ModuleManager;
use CaptainPbx\CaptainCore\Config\ApplyState;
use CaptainPbx\CaptainCore\CoreVersion;
use CaptainPbx\CaptainCore\Ops\SystemAgent;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Channel check / download / verify / apply / rollback. Live tree is never
 * touched until the operator confirms Apply.
 */
final class ModuleChannelService
{
    public function __construct(
        private readonly ModuleManager $modules,
        private readonly MigrationRunner $migrations,
        private readonly ChannelStore $store,
        private readonly SystemAgent $agent,
        private readonly AuditHook $audit,
        private readonly AppLogger $log,
        #[Autowire('%env(CAPTAIN_CHANNEL_INDEX_URL)%')]
        private readonly string $indexUrl,
        #[Autowire('%env(CAPTAIN_CHANNEL_PUBLIC_KEY)%')]
        private readonly string $publicKeyPath,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
        #[Autowire('%captain.modules_dir%')]
        private readonly string $modulesDirectory,
        #[Autowire('%env(CAPTAIN_CHANNEL_MODULES_DIR)%')]
        private readonly string $applyModulesDirectory,
        private readonly CoreVersion $version,
        private readonly ModuleCatalog $catalog,
        private readonly ApplyState $apply,
        private readonly RuntimeRefresh $refresh,
    ) {
    }

    /**
     * Modules published on the channel that this appliance does not have yet, with whether each can
     * be installed right now and, if not, why.
     *
     * @return list<array<string, mixed>>
     */
    public function available(): array
    {
        $index = $this->cachedIndex();
        if ($index === null) {
            return [];
        }
        $have = [];
        foreach ($this->modules->list() as $row) {
            $have[(string) $row['id']] = $row;
        }
        $out = [];
        foreach (array_keys($index->modules) as $id) {
            if (isset($have[$id])) {
                continue;
            }
            $pkg = $index->current($id);
            if ($pkg === null) {
                continue;
            }
            $coreOk = !Semver::greaterThan($pkg->minCoreVersion, Semver::normalize($this->version->get()));
            $missing = [];
            foreach ($pkg->depends as $dep) {
                $enabled = isset($have[$dep]) && in_array((string) ($have[$dep]['status'] ?? ''), ['installed', 'enabled'], true);
                if (!$enabled) {
                    $missing[] = $dep;
                }
            }
            $reason = !$coreOk ? 'core_too_old' : ($missing !== [] ? 'missing_dependencies' : null);
            $out[] = [
                'id' => $id,
                'name' => $pkg->name !== '' ? $pkg->name : $id,
                'description' => $pkg->description,
                'version' => $pkg->version,
                'min_core_version' => $pkg->minCoreVersion,
                'core_version' => Semver::normalize($this->version->get()),
                'depends' => $pkg->depends,
                'missing_dependencies' => $missing,
                'changelog' => $pkg->changelog,
                'can_install' => $reason === null,
                'blocked_reason' => $reason,
            ];
        }
        usort($out, static fn (array $a, array $b): int => strcmp((string) $a['name'], (string) $b['name']));

        return $out;
    }

    /**
     * Download, verify and install a module that is not on this appliance yet, then make the running
     * system pick it up (PHP container, event ingest, Asterisk).
     *
     * @return array<string, mixed>
     */
    public function installNew(string $id): array
    {
        $this->assertNotTest();
        foreach ($this->modules->list() as $row) {
            if ((string) $row['id'] === $id) {
                throw new ConflictException('This module is already on this appliance: ' . $id);
            }
        }
        $pkg = $this->requireCurrent($id);
        $this->assertCoreCompatible($pkg);
        $this->assertApplyTarget();
        foreach ($this->available() as $candidate) {
            if ($candidate['id'] === $id && !$candidate['can_install']) {
                throw new ConflictException('Install these modules first: ' . implode(', ', $candidate['missing_dependencies']));
            }
        }
        $this->download($id);
        $dest = $this->store->stagingTarball($id, $pkg->version);
        $result = $this->agent->call('module.package.apply', [
            'id' => $id,
            'version' => $pkg->version,
            'from_version' => '',
            'tarball' => $dest,
            'sha256' => $pkg->sha256,
            'auto_rollback' => '1',
            'modules_dir' => $this->applyDirectory(),
            'tables' => '',
        ]);
        if (!$result->ok) {
            $this->fail('module.package.install', $id, $pkg->version, $result->error ?? $result->message);
        }
        $this->catalog->reload();
        try {
            $installed = $this->modules->install($id);
        } catch (\Throwable $e) {
            $this->log->error('system', 'module.package.install', 'Install failed after unpack', ['id' => $id, 'error' => $e->getMessage()]);
            throw new ConflictException('The package was unpacked but could not be installed: ' . $e->getMessage());
        }
        @unlink($dest);
        // Container cache, PHP-FPM and event ingest are refreshed once this response is sent.
        $this->refresh->request();
        $this->apply->markPending();
        $runtime = ['refresh' => 'after_response', 'apply' => 'pending'];
        $this->audit('module.package.install', $id, ['version' => $pkg->version, 'migrations' => $installed['applied'] ?? 0] + $runtime);
        $this->log->info('system', 'module.package.install', 'New module installed from the channel', ['id' => $id, 'version' => $pkg->version]);

        return [
            'id' => $id,
            'version' => $pkg->version,
            'installed' => $installed,
            'runtime' => $runtime,
            'module' => $this->describe($id),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        $index = $this->cachedIndex();
        $out = [];
        foreach ($this->modules->list() as $row) {
            $out[] = $this->enrich($row, $index);
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    public function check(): array
    {
        if ($this->environment === 'test') {
            return [
                'checked_at' => 'test',
                'source' => $this->indexUrl,
                'modules' => $this->list(),
                'categories' => $this->modules->menuCategories(),
                'updates' => 0,
            ];
        }
        $this->store->ensureWritable();
        $raw = $this->fetchIndexBody();
        $index = ChannelIndex::fromJson($raw);
        file_put_contents($this->store->cachedIndexPath(), json_encode($index->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
        $checkedAt = gmdate('c');
        file_put_contents($this->store->checkedAtPath(), $checkedAt . "\n");
        $modules = [];
        $updates = 0;
        foreach ($this->modules->list() as $row) {
            $enriched = $this->enrich($row, $index);
            $modules[] = $enriched;
            if (!empty($enriched['channel_update_available'])) {
                $updates++;
            }
        }
        $this->audit('module.channel.check', 'ok', [
            'source' => $this->indexUrl,
            'updates' => $updates,
        ]);
        $this->log->info('system', 'module.channel.check', 'Channel index refreshed', [
            'source' => $this->indexUrl,
            'updates' => $updates,
        ]);

        return [
            'checked_at' => $checkedAt,
            'source' => $this->indexUrl,
            'modules' => $modules,
            'categories' => $this->modules->menuCategories(),
            'updates' => $updates,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function download(string $id): array
    {
        $this->assertNotTest();
        $pkg = $this->requireCurrent($id);
        $this->store->ensureWritable();
        $dest = $this->store->stagingTarball($id, $pkg->version);
        $result = $this->agent->call('module.package.download', [
            'id' => $id,
            'version' => $pkg->version,
            'url' => $pkg->url,
            'sha256' => $pkg->sha256,
            'dest' => $dest,
        ]);
        if (!$result->ok) {
            $this->fail('module.package.download', $id, $pkg->version, $result->error ?? $result->message);
        }
        $this->verifyLocal($dest, $pkg);
        $this->audit('module.package.download', $id, [
            'version' => $pkg->version,
            'sha256' => $pkg->sha256,
            'path' => $dest,
        ]);
        $this->log->info('system', 'module.package.download', 'Package staged and verified', [
            'id' => $id,
            'version' => $pkg->version,
            'sha256' => $pkg->sha256,
        ]);

        return [
            'id' => $id,
            'version' => $pkg->version,
            'path' => $dest,
            'sha256' => $pkg->sha256,
            'verified' => true,
            'ready' => true,
            'changelog' => $pkg->changelog,
            'module' => $this->describe($id),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function apply(string $id, bool $autoRollback = true): array
    {
        $this->assertNotTest();
        $pkg = $this->requireCurrent($id);
        $dest = $this->store->stagingTarball($id, $pkg->version);
        if (!is_file($dest)) {
            throw new ConflictException('Download and verify the package before apply: ' . $id);
        }
        $this->verifyLocal($dest, $pkg);
        $this->assertCoreCompatible($pkg);
        $from = (string) ($this->modules->describe($id)['installed_version'] ?? $this->modules->describe($id)['package_version'] ?? '');
        $this->assertApplyTarget();
        $result = $this->agent->call('module.package.apply', [
            'id' => $id,
            'version' => $pkg->version,
            'from_version' => $from,
            'tarball' => $dest,
            'sha256' => $pkg->sha256,
            'auto_rollback' => $autoRollback ? '1' : '0',
            'modules_dir' => $this->applyDirectory(),
            'tables' => implode(',', $this->migrations->ownedTables($id)),
        ]);
        if (!$result->ok) {
            $this->fail('module.package.apply', $id, $pkg->version, $result->error ?? $result->message, [
                'from' => $from,
                'auto_rollback' => $autoRollback,
            ]);
        }
        try {
            $upgrade = $this->modules->recordPackageVersion($id, $pkg->version);
        } catch (\Throwable $e) {
            $this->log->error('system', 'module.package.apply', 'Migrations failed', [
                'id' => $id,
                'error' => $e->getMessage(),
            ]);
            if ($autoRollback) {
                $this->rollback($id, 'auto');
                throw new ConflictException('Module apply failed during migrations and was rolled back: ' . $e->getMessage());
            }
            throw $e;
        }
        @unlink($dest);
        $this->audit('module.package.apply', $id, [
            'from' => $from,
            'to' => $pkg->version,
            'auto_rollback' => $autoRollback,
            'migrations' => $upgrade['applied'] ?? 0,
        ]);
        $this->log->info('system', 'module.package.apply', 'Module package applied', [
            'id' => $id,
            'from' => $from,
            'to' => $pkg->version,
        ]);

        return [
            'id' => $id,
            'from' => $from,
            'to' => $pkg->version,
            'applied' => $upgrade,
            'agent' => $result->data,
            'module' => $this->describe($id),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rollback(string $id, string $reason = 'operator'): array
    {
        $this->assertNotTest();
        $this->assertApplyTarget();
        $row = $this->describe($id);
        $from = (string) ($row['installed_version'] ?? $row['package_version'] ?? '');
        $previous = $this->cachedIndex()?->previous($id);
        $to = $this->store->previousStored($id, $from)
            ?? $previous?->version
            ?? (string) ($row['channel_previous_version'] ?? '');
        if ($to === '') {
            throw new ConflictException('No previous package is stored for ' . $id);
        }
        $result = $this->agent->call('module.package.rollback', [
            'id' => $id,
            'to_version' => $to,
            'modules_dir' => $this->applyDirectory(),
        ]);
        if (!$result->ok) {
            $this->fail('module.package.rollback', $id, $to, $result->error ?? $result->message, ['reason' => $reason]);
        }
        try {
            $this->modules->recordPackageVersion($id, $to);
        } catch (\Throwable $e) {
            $this->log->error('system', 'module.package.rollback', 'Post-rollback migrate failed', [
                'id' => $id,
                'error' => $e->getMessage(),
            ]);
        }
        $this->audit('module.package.rollback', $id, [
            'from' => $from,
            'to' => $to,
            'reason' => $reason,
        ]);
        $this->log->warning('system', 'module.package.rollback', 'Module package rolled back', [
            'id' => $id,
            'from' => $from,
            'to' => $to,
            'reason' => $reason,
        ]);

        return [
            'id' => $id,
            'from' => $from,
            'to' => $to,
            'reason' => $reason,
            'module' => $this->describe($id),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function describe(string $id): array
    {
        return $this->enrich($this->modules->describe($id), $this->cachedIndex());
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function enrich(array $row, ?ChannelIndex $index): array
    {
        $id = (string) $row['id'];
        $installed = (string) ($row['installed_version'] ?? $row['package_version'] ?? '0.0.0');
        $current = $index?->current($id);
        $previous = $index?->previous($id);
        $staging = $current !== null ? $this->store->stagingTarball($id, $current->version) : '';
        $update = $current !== null && Semver::greaterThan($current->version, $installed);
        $ready = $update && is_file($staging);
        $row['channel_version'] = $current?->version;
        $row['channel_previous_version'] = $previous?->version;
        $row['channel_update_available'] = $update;
        $row['channel_ready'] = $ready;
        $row['channel_changelog'] = $current?->changelog;
        $row['channel_min_core_version'] = $current?->minCoreVersion;
        $row['can_channel_download'] = $update && !$ready;
        $row['can_channel_apply'] = $ready;
        $row['stored_previous_version'] = $this->store->previousStored($id, $installed);
        $row['can_channel_rollback'] = $row['stored_previous_version'] !== null;

        return $row;
    }

    private function cachedIndex(): ?ChannelIndex
    {
        $path = $this->store->cachedIndexPath();
        if (!is_file($path)) {
            return null;
        }
        try {
            return ChannelIndex::fromJson((string) file_get_contents($path));
        } catch (\Throwable) {
            return null;
        }
    }

    private function fetchIndexBody(): string
    {
        $url = trim($this->indexUrl);
        if ($url === '') {
            throw new ConflictException('Channel index URL is not configured');
        }
        if (str_starts_with($url, 'file://')) {
            $path = substr($url, 7);
            $body = @file_get_contents($path);
            if (!is_string($body) || $body === '') {
                throw new ConflictException('Cannot read local channel index: ' . $path);
            }

            return $body;
        }
        if (is_file($url)) {
            $body = (string) file_get_contents($url);
            if ($body === '') {
                throw new ConflictException('Channel index is empty: ' . $url);
            }

            return $body;
        }
        $result = $this->agent->call('module.channel.fetch', ['url' => $url]);
        if ($result->ok && isset($result->data['body']) && is_string($result->data['body']) && $result->data['body'] !== '') {
            return $result->data['body'];
        }
        $cached = $result->ok && isset($result->data['path']) && is_string($result->data['path'])
            ? @file_get_contents($result->data['path'])
            : false;
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }
        $local = $this->localIndexPath();
        if ($local !== null) {
            $body = (string) file_get_contents($local);
            if ($body !== '') {
                $this->log->warning('system', 'module.channel.check', 'Remote channel unavailable; using local index', [
                    'url' => $url,
                    'local' => $local,
                    'error' => $result->error ?? 'fetch failed',
                ]);

                return $body;
            }
        }
        throw new ConflictException($result->error ?? 'Unable to fetch channel index');
    }

    private function localIndexPath(): ?string
    {
        $key = trim($this->publicKeyPath);
        $candidates = [];
        if ($key !== '') {
            $candidates[] = dirname($key, 2) . '/channel/v1/index.json';
        }
        $candidates[] = '/usr/src/captainpbx-release/channel/v1/index.json';
        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    private function requireCurrent(string $id): ChannelPackage
    {
        $index = $this->cachedIndex();
        if ($index === null) {
            throw new ConflictException('Check for updates before downloading');
        }
        $pkg = $index->current($id);
        if ($pkg === null) {
            throw new NotFoundException('No channel package for module: ' . $id);
        }

        return $pkg;
    }

    private function verifyLocal(string $path, ChannelPackage $pkg): void
    {
        if (!is_file($path)) {
            throw new ConflictException('Staged package is missing');
        }
        $sha = ChannelSigner::sha256File($path);
        if ($pkg->sha256 !== '' && !hash_equals($pkg->sha256, $sha)) {
            @unlink($path);
            $this->fail('module.package.verify', $pkg->id, $pkg->version, 'SHA-256 mismatch');
        }
        $bytes = file_get_contents($path);
        $public = is_file($this->publicKeyPath) ? trim((string) file_get_contents($this->publicKeyPath)) : '';
        if ($public !== '' && $pkg->sig !== '' && is_string($bytes) && !ChannelSigner::verify($bytes, $pkg->sig, $public)) {
            @unlink($path);
            $this->fail('module.package.verify', $pkg->id, $pkg->version, 'Signature mismatch');
        }
        $this->audit('module.package.verify', $pkg->id, [
            'version' => $pkg->version,
            'sha256' => $sha,
        ]);
    }

    private function assertCoreCompatible(ChannelPackage $pkg): void
    {
        if (Semver::greaterThan($pkg->minCoreVersion, Semver::normalize($this->version->get()))) {
            throw new ConflictException(
                'This package needs Captain Core ' . $pkg->minCoreVersion . ' (this appliance is ' . $this->version->get() . ')',
            );
        }
    }

    private function applyDirectory(): string
    {
        $dir = trim($this->applyModulesDirectory);
        if ($dir === '') {
            $dir = '/opt/captainpbx/modules';
        }

        return rtrim($dir, '/');
    }

    private function assertApplyTarget(): void
    {
        $dir = $this->applyDirectory();
        if (str_contains($dir, '/usr/src/captainpbx-modules')) {
            throw new ConflictException(
                'Channel apply refuses to overwrite the development module tree. Use /opt/captainpbx/modules on the appliance.',
            );
        }
    }

    private function assertNotTest(): void
    {
        if ($this->environment === 'test') {
            throw new ConflictException('Test environment does not download or apply channel packages.');
        }
    }

    /**
     * @param array<string, mixed> $after
     */
    private function fail(string $action, string $id, string $version, string $error, array $after = []): never
    {
        $this->audit($action, $id, $after + ['version' => $version, 'error' => $error], ok: false);
        $this->log->error('system', $action, $error, ['id' => $id, 'version' => $version]);
        throw new ConflictException($error);
    }

    /**
     * @param array<string, mixed> $after
     */
    private function audit(string $action, string $entityId, array $after, bool $ok = true): void
    {
        $this->audit->record(new AuditEvent(
            action: $action,
            table: 'framework_modules',
            kind: TableKind::SYSTEM,
            entityId: $entityId,
            tenantId: null,
            before: $ok ? null : ['ok' => false],
            after: $after,
        ));
    }
}
