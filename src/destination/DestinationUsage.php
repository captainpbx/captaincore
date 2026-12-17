<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Destination;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;

/** Names what sends calls to a destination, so it is not deleted while it is in use. */
interface DestinationUsage
{
    /** @return list<string> for example "IVR: Main menu" */
    public function usedBy(TenantContext $context, string $type, string $id): array;
}
