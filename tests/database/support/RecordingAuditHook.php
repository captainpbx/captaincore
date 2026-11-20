<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Database\Support;

use CaptainPbx\CaptainCore\Database\Audit\AuditEvent;
use CaptainPbx\CaptainCore\Database\Audit\AuditHook;

final class RecordingAuditHook implements AuditHook
{
    /** @var list<AuditEvent> */
    public array $events = [];

    public function record(AuditEvent $event): void
    {
        $this->events[] = $event;
    }
}
