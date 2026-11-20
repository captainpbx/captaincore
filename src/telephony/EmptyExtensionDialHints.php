<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

final class EmptyExtensionDialHints implements ExtensionDialHints
{
    public function dialableExtensions(): array
    {
        return [];
    }
}
