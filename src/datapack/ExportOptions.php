<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\DataPack;

final class ExportOptions
{
    /**
     * @param 'appliance'|'tenant' $scope
     */
    public function __construct(
        public readonly string $scope = 'appliance',
        public readonly ?string $tenantId = null,
        public readonly bool $includeSecrets = false,
        public readonly ?string $since = null,
        public readonly ?string $cursor = null,
        public readonly ?DataPackProgress $progress = null,
    ) {
    }

    public function withProgress(?DataPackProgress $progress): self
    {
        return new self(
            scope: $this->scope,
            tenantId: $this->tenantId,
            includeSecrets: $this->includeSecrets,
            since: $this->since,
            cursor: $this->cursor,
            progress: $progress,
        );
    }
}
