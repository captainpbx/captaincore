<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Asterisk;

final class UnconfiguredAriClient implements AriClient
{
    public function ping(): bool
    {
        return false;
    }
}
