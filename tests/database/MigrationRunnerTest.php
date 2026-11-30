<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Database;

use CaptainPbx\CaptainCore\Database\Migration\Migration;
use CaptainPbx\CaptainCore\Database\Migration\MigrationLocator;
use CaptainPbx\CaptainCore\Database\Migration\MigrationRunner;
use CaptainPbx\CaptainCore\Database\Schema\Blueprint;
use CaptainPbx\CaptainCore\Database\Schema\Schema;
use CaptainPbx\CaptainCore\Database\TableKind;
use CaptainPbx\CaptainCore\Module\ModuleCatalog;
use CaptainPbx\CaptainCore\Module\ModuleDependencyValidator;
use CaptainPbx\CaptainCore\Module\ModuleManifestParser;
use CaptainPbx\Tests\Database\Support\Harness;
use PHPUnit\Framework\TestCase;

final class MigrationRunnerTest extends TestCase
{
    public function testAppliesOnceAndIsIdempotent(): void
    {
        $harness = Harness::sqlite(false);
        $root = dirname(__DIR__, 2);
        $modules = function_exists('captain_modules_dir') ? captain_modules_dir() : dirname($root) . '/captainpbx-modules';
        $locator = new MigrationLocator(
            $root . '/database',
            $modules,
            new ModuleCatalog($modules, new ModuleManifestParser(), new ModuleDependencyValidator()),
            new ModuleDependencyValidator(),
        );
        $runner = new MigrationRunner($harness->connection, $harness->schema, $harness->clock, $locator);

        $migration = new class implements Migration {
            public function module(): string
            {
                return 'probe';
            }

            public function version(): string
            {
                return '001';
            }

            public function description(): string
            {
                return 'probe_flags';
            }

            public function up(Schema $schema): void
            {
                $schema->create('probe_flags', TableKind::SYSTEM, function (Blueprint $table): void {
                    $table->ulidPrimary();
                    $table->string('key', 64);
                    $table->unique(['key']);
                });
            }
        };

        self::assertSame(1, $runner->applyMigrations([$migration]));
        self::assertSame(0, $runner->applyMigrations([$migration]));
        self::assertTrue($harness->schema->hasTable(MigrationRunner::TABLE));
        self::assertTrue($harness->schema->hasTable('probe_flags'));
        self::assertSame(1, $runner->appliedCount());
    }

    public function testLocatorReadsModuleDatabaseFiles(): void
    {
        $found = MigrationLocator::fromDirectories([
            'probe' => dirname(__DIR__, 2) . '/tests/fixtures/database/probe',
        ]);
        self::assertCount(1, $found);
        self::assertSame('probe', $found[0]->module);
        self::assertSame('001', $found[0]->version);
    }

    public function testImplementedModuleTreesContributeFeatureTables(): void
    {
        $harness = Harness::sqlite(false);
        $root = dirname(__DIR__, 2);
        $modules = dirname($root) . '/captainpbx-modules';
        $runner = new MigrationRunner(
            $harness->connection,
            $harness->schema,
            $harness->clock,
            new MigrationLocator(
                $root . '/database',
                $modules,
                new ModuleCatalog($modules, new ModuleManifestParser(), new ModuleDependencyValidator()),
                new ModuleDependencyValidator(),
            ),
        );

        self::assertSame(117, $runner->migrate());
        self::assertTrue($harness->schema->hasTable(MigrationRunner::TABLE));
        self::assertTrue($harness->schema->hasTable(MigrationRunner::MODULES_TABLE));
        self::assertTrue($harness->schema->hasTable('auth_accounts'));
        self::assertTrue($harness->schema->hasTable('auth_account_preferences'));
        self::assertTrue($harness->schema->hasTable('auth_tenant_logins'));
        self::assertTrue($harness->schema->hasTable('tenants_tenants'));
        self::assertTrue($harness->schema->hasTable('users_profiles'));
        self::assertTrue($harness->schema->hasTable('users_user_identities'));
        self::assertTrue($harness->schema->hasTable('extensions_extensions'));
        self::assertTrue($harness->schema->hasTable('devices_devices'));
        self::assertTrue($harness->schema->hasTable('groups_groups'));
        self::assertTrue($harness->schema->hasTable('trunks_trunks'));
        self::assertTrue($harness->schema->hasTable('inbound_routes'));
        self::assertTrue($harness->schema->hasTable('outbound_routes'));
        self::assertTrue($harness->schema->hasTable('outbound_patterns'));
        self::assertTrue($harness->schema->hasTable('outbound_route_trunks'));
        self::assertTrue($harness->schema->hasTable('endpointwatch_alert_settings'));
        self::assertTrue($harness->schema->hasTable('endpointwatch_alerts_active'));
        self::assertTrue($harness->schema->hasTable('endpointwatch_endpoint_samples'));
        self::assertTrue($harness->schema->hasTable('ivr_flows'));
        self::assertTrue($harness->schema->hasTable('ivr_nodes'));
        self::assertTrue($harness->schema->hasTable('ivr_edges'));
        self::assertTrue($harness->schema->hasTable('ivr_path_events'));
        self::assertTrue($harness->schema->hasTable('parking_lots'));
        self::assertTrue($harness->schema->hasTable('parking_lot_spaces'));
        self::assertTrue($harness->schema->hasTable('page_groups'));
        self::assertTrue($harness->schema->hasTable('page_group_members'));
        self::assertFalse($harness->schema->hasTable('extensions_endpoints'));
        self::assertTrue($harness->schema->hasTable('cdr_records'));
        self::assertTrue($harness->schema->hasColumn('cdr_records', 'direction'));
        self::assertTrue($harness->schema->hasColumn('cdr_records', 'did'));
        self::assertTrue($harness->schema->hasColumn('cdr_records', 'recording_relative'));
        self::assertTrue($harness->schema->hasColumn('cdr_records', 'original_destination'));
        self::assertTrue($harness->schema->hasColumn('cdr_records', 'orig_channel'));
        self::assertTrue($harness->schema->hasTable('cdr_link_aliases'));
        self::assertTrue($harness->schema->hasTable('audit_events'));
        self::assertTrue($harness->schema->hasColumn('audit_events', 'request_json'));
        self::assertTrue($harness->schema->hasColumn('audit_events', 'actor_username'));
        self::assertTrue($harness->schema->hasTable('cel_ingest_checkpoint'));
        self::assertTrue($harness->schema->hasTable('settings_retention'));
        self::assertTrue($harness->schema->hasColumn('settings_platform', 'timezone'));
        self::assertTrue($harness->schema->hasColumn('settings_platform', 'language'));
        self::assertTrue($harness->schema->hasTable('captaincore_job_schedules'));
        self::assertTrue($harness->schema->hasTable('captaincore_job_runs'));
        self::assertFalse($harness->schema->hasTable('event_ingest_cursor'));
        self::assertFalse($harness->schema->hasTable('users_accounts'));
        self::assertFalse($harness->schema->hasTable('asteriskcdrdb'));
        $indexes = $harness->connection->select("SELECT name FROM sqlite_master WHERE type = 'index'");
        $names = array_map(static fn (array $row): string => (string) $row['name'], $indexes);
        self::assertContains('audit_events_created_at_idx', $names);
        self::assertContains('auth_login_events_created_at_idx', $names);
        self::assertContains('cdr_records_tenant_id_start_at_idx', $names);
        self::assertContains('cdr_records_tenant_id_start_at_direction_idx', $names);
        self::assertContains('devices_devices_tenant_id_registered_idx', $names);
        self::assertContains('auth_tenant_logins_tenant_id_username_uq', $names);
        self::assertNotContains('auth_accounts_username_uq', $names);
    }

    public function testLocatorReadsYamlSchemaFiles(): void
    {
        $found = MigrationLocator::fromDirectories([
            'probe' => dirname(__DIR__, 2) . '/tests/fixtures/database/yaml_probe',
        ]);
        self::assertCount(1, $found);
        self::assertSame('probe', $found[0]->module);
        self::assertSame('001', $found[0]->version);
        self::assertSame('create_yaml_items', $found[0]->description);
        $harness = Harness::sqlite(false);
        $found[0]->migration->up($harness->schema);
        self::assertTrue($harness->schema->hasTable('yaml_items'));
    }

    public function testCreateIndexSkipsWhenUniqueAlreadyExists(): void
    {
        // Mirrors captainai 001 (unique on driver) + 003 (re-declare unique) on fresh install.
        $harness = Harness::sqlite(false);
        $harness->schema->create('vendors_probe', TableKind::SYSTEM, function (Blueprint $table): void {
            $table->ulidPrimary();
            $table->string('driver', 32);
            $table->unique(['driver']);
        });
        self::assertTrue($harness->schema->hasIndex('vendors_probe', 'vendors_probe_driver_uq'));
        $harness->schema->createIndex('vendors_probe', ['driver'], true);
        self::assertTrue($harness->schema->hasIndex('vendors_probe', 'vendors_probe_driver_uq'));
    }
}
