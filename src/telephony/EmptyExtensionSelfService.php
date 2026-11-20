<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

final class EmptyExtensionSelfService implements ExtensionSelfService
{
    public function snapshot(string $userId): ?array
    {
        return null;
    }

    public function updateFeatures(string $userId, array $payload): array
    {
        return [];
    }
}
