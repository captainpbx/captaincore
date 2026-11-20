<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Asterisk;

interface AriClient
{
    public function ping(): bool;
}
