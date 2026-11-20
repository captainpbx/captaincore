<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\I18n;

final class NullUiLocaleOverride implements UiLocaleOverride
{
    public function locale(): ?string
    {
        return null;
    }
}
