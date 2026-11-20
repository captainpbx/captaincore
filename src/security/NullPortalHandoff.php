<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security;

use RuntimeException;

final class NullPortalHandoff implements PortalHandoff
{
    public function issueForExtension(string $extensionId): array
    {
        throw new RuntimeException('Portal open is not available on this appliance');
    }

    public function consume(string $ticket): array
    {
        throw new RuntimeException('Portal open is not available on this appliance');
    }
}
