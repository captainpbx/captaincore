<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Config;

final class NullUserDialplanPush implements UserDialplanPush
{
    public function push(): bool
    {
        return false;
    }
}
