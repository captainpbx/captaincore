<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Events;

/**
 * Latest-wins AMI (DeviceStateChange, queue member status). Never XADD onto the
 * durable CDR/queue-fact streams.
 */
interface AmiHotFanout
{
    /**
     * @param array<string, string> $headers
     */
    public function handle(string $eventName, array $headers): void;
}
