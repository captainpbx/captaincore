<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Http;

use CaptainPbx\CaptainCore\Database\DatabaseStatus;
use CaptainPbx\CaptainCore\Module\ModuleLoader;
use CaptainPbx\CaptainCore\Platform;
use CaptainPbx\CaptainCore\Security\PasswordHasher;

/**
 * @phpstan-type StatusArray array{
 *     name: string,
 *     phase: string,
 *     php_meets_contract: bool,
 *     php_foundation: string,
 *     runtime_user: string,
 *     asterisk_user: string,
 *     asterisk_lts: string,
 *     stack: list<string>,
 *     modules_discovered: list<string>,
 *     modules_booted: list<string>,
 *     module_loading: bool,
 *     message: string,
 *     database: array{
 *         configured: bool,
 *         driver: string,
 *         connected: bool,
 *         identifier: string,
 *         isolation: string,
 *         table_kinds: list<string>,
 *         migrations_applied: int
 *     },
     *     security: array{
     *         csrf: bool,
     *         password_algo: string,
     *         sso_implemented: bool
     *     },
     *     tenancy: array{
     *         resolver: string,
     *         header: string
     *     }
     * }
 */
final class StatusDocument
{
    /**
     * @param list<string> $stack
     * @param list<string> $discovered
     * @param list<string> $booted
     * @param array{
     *     configured: bool,
     *     driver: string,
     *     connected: bool,
     *     identifier: string,
     *     isolation: string,
     *     table_kinds: list<string>,
     *     migrations_applied: int
     * } $database
     * @param array{csrf: bool, password_algo: string, sso_implemented: bool} $security
     * @param array{resolver: string, header: string} $tenancy
     */
    public function __construct(
        private readonly string $name,
        private readonly string $phase,
        private readonly bool $phpMeetsContract,
        private readonly string $phpFoundation,
        private readonly string $runtimeUser,
        private readonly string $asteriskUser,
        private readonly string $asteriskLts,
        private readonly array $stack,
        private readonly array $discovered,
        private readonly array $booted,
        private readonly bool $moduleLoading,
        private readonly string $message,
        private readonly array $database,
        private readonly array $security,
        private readonly array $tenancy = ['resolver' => 'session_and_header', 'header' => 'X-Captain-Tenant'],
    ) {
    }

    public static function fromPlatform(
        Platform $platform,
        ModuleLoader $loader,
        ?DatabaseStatus $database = null,
        ?PasswordHasher $hasher = null,
    ): self {
        $loader->load();

        return new self(
            $platform->name(),
            $platform->phase(),
            $platform->phpMeetsContract(),
            $platform->phpFoundation(),
            $platform->runtimeUser(),
            $platform->asteriskUser(),
            $platform->asteriskLts(),
            $platform->stack(),
            $loader->discoveredIds(),
            $loader->bootedIds(),
            $loader->isModuleLoadingEnabled(),
            'CaptainPBX control plane: tenants, users, extensions, PJSIP and dialplan, event ingest, reports, audit, logs.',
            $database?->toArray() ?? [
                'configured' => false,
                'driver' => 'none',
                'connected' => false,
                'identifier' => 'ulid-char26',
                'isolation' => 'shared_schema_tenant_id',
                'table_kinds' => ['SYSTEM', 'GLOBAL', 'TENANT'],
                'migrations_applied' => 0,
            ],
            [
                'csrf' => true,
                'password_algo' => $hasher?->algorithm() ?? 'argon2id',
                'sso_implemented' => false,
            ],
        );
    }

    /**
     * @return StatusArray
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'phase' => $this->phase,
            'php_meets_contract' => $this->phpMeetsContract,
            'php_foundation' => $this->phpFoundation,
            'runtime_user' => $this->runtimeUser,
            'asterisk_user' => $this->asteriskUser,
            'asterisk_lts' => $this->asteriskLts,
            'stack' => $this->stack,
            'modules_discovered' => $this->discovered,
            'modules_booted' => $this->booted,
            'module_loading' => $this->moduleLoading,
            'message' => $this->message,
            'database' => $this->database,
            'security' => $this->security,
            'tenancy' => $this->tenancy,
        ];
    }
}
