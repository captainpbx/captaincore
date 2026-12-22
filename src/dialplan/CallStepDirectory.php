<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Dialplan;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;

interface CallStepDirectory
{
    /** @return list<CallStep> the steps this organization may use, by name */
    public function available(TenantContext $context): array;
}
