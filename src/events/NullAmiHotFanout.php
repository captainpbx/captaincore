<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Events;

final class NullAmiHotFanout implements AmiHotFanout
{
    public function handle(string $eventName, array $headers): void
    {
    }
}
