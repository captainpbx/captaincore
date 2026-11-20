<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

use CaptainPbx\CaptainCore\Http\ConflictException;

final class EmptySoftphoneBootstrap implements SoftphoneBootstrap
{
    public function session(?string $extensionId = null): array
    {
        throw new ConflictException('Browser phone is not available.');
    }

    public function clientLoad(): array
    {
        return [];
    }
}
