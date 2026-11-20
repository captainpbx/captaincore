<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\I18n;

/**
 * Optional per-identity UI locale. Null/unknown means use the appliance default.
 */
interface UiLocaleOverride
{
    public function locale(): ?string;
}
