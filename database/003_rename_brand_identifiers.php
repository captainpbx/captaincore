<?php

declare(strict_types=1);

use CaptainPbx\CaptainCore\Database\Migration\Migration;
use CaptainPbx\CaptainCore\Database\Schema\Schema;

return new class implements Migration {
    public function module(): string
    {
        return 'framework';
    }

    public function version(): string
    {
        return '003';
    }

    public function description(): string
    {
        return 'rename_brand_identifiers';
    }

    public function up(Schema $schema): void
    {
        $tables = [
            'xnerve_job_schedules' => 'captaincore_job_schedules',
            'xnerve_job_runs' => 'captaincore_job_runs',
            'xnerve_notifications' => 'captaincore_notifications',
        ];
        foreach ($tables as $from => $to) {
            if ($schema->hasTable($from) && !$schema->hasTable($to)) {
                $schema->renameTable($from, $to);
            }
        }

        if ($schema->hasTable('framework_modules')) {
            $schema->execute("UPDATE framework_modules SET module_id = 'captainshield' WHERE module_id = 'xecure'");
            $schema->execute("UPDATE framework_modules SET module_id = 'captainsystem' WHERE module_id = 'syscaptain'");
        }

        if ($schema->hasTable('framework_schema_migrations')) {
            $schema->execute("UPDATE framework_schema_migrations SET module = 'captainshield' WHERE module = 'xecure'");
            $schema->execute("UPDATE framework_schema_migrations SET module = 'captainsystem' WHERE module = 'syscaptain'");
        }

        if ($schema->hasTable('users_role_permissions')) {
            $schema->execute(
                "UPDATE users_role_permissions SET permission = REPLACE(permission, 'xecure.', 'captainshield.') WHERE permission LIKE 'xecure.%'",
            );
            $schema->execute(
                "UPDATE users_role_permissions SET permission = REPLACE(permission, 'syscaptain.', 'captainsystem.') WHERE permission LIKE 'syscaptain.%'",
            );
        }

        if ($schema->hasTable('settings_platform')) {
            $schema->execute("UPDATE settings_platform SET product_name = 'CaptainPBX' WHERE product_name = 'CaptainPBX'");
        }

        foreach (['captaincore_job_schedules', 'captaincore_job_runs'] as $table) {
            if ($schema->hasTable($table)) {
                $schema->execute(
                    "UPDATE {$table} SET type_id = REPLACE(type_id, 'xecure-', 'captainshield-') WHERE type_id LIKE 'xecure-%'",
                );
                $schema->execute(
                    "UPDATE {$table} SET type_id = REPLACE(type_id, 'xecure.', 'captainshield.') WHERE type_id LIKE 'xecure.%'",
                );
            }
        }

        if ($schema->hasTable('audit_events')) {
            $schema->execute(
                "UPDATE audit_events SET entity_type = REPLACE(entity_type, 'xecure_', 'captainshield_') WHERE entity_type LIKE 'xecure_%'",
            );
        }
    }
};
