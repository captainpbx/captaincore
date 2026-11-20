<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database;

use DateTimeImmutable;

interface Clock
{
    public function now(): DateTimeImmutable;
}
