<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\DataPack;

/**
 * Optional progress sink for pack export/import (Vault logs, Bulk jobs, CLI).
 */
interface DataPackProgress
{
    /**
     * @param array<string, mixed> $context
     */
    public function info(string $message, array $context = []): void;
}
