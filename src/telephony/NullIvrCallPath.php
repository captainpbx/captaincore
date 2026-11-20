<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

/** Default when the IVR module is disabled or not bound. */
final class NullIvrCallPath implements IvrCallPath
{
    public function stepsForLinkedid(string $linkedid): array
    {
        return [];
    }
}
