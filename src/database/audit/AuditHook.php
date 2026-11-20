<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database\Audit;

interface AuditHook
{
    public function record(AuditEvent $event): void;
}
