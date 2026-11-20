<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\DataPack;

final class ImportOptions
{
    /**
     * @param 'replace'|'merge' $mode
     * @param 'appliance'|'tenant' $scope
     */
    public function __construct(
        public readonly string $mode = 'merge',
        public readonly string $scope = 'appliance',
        public readonly ?string $tenantId = null,
        public readonly bool $includeSecrets = false,
        public readonly bool $dryRun = false,
        public readonly ?DataPackProgress $progress = null,
    ) {
    }

    public function withProgress(?DataPackProgress $progress): self
    {
        return new self(
            mode: $this->mode,
            scope: $this->scope,
            tenantId: $this->tenantId,
            includeSecrets: $this->includeSecrets,
            dryRun: $this->dryRun,
            progress: $progress,
        );
    }
}
