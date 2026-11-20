<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Asterisk;

final class FakeAriClient implements AriClient
{
    private bool $up = true;

    public function ping(): bool
    {
        return $this->up;
    }

    public function setUp(bool $up): void
    {
        $this->up = $up;
    }
}
