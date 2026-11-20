<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database\Migration;

final readonly class DiscoveredMigration
{
    public function __construct(
        public string $module,
        public string $version,
        public string $description,
        public string $path,
        public Migration $migration,
    ) {
    }

    public function key(): string
    {
        return $this->module . ':' . $this->version;
    }
}
