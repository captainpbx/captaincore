<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database\Audit;

final class NullAuditHook implements AuditHook
{
    public function record(AuditEvent $event): void
    {
    }
}
