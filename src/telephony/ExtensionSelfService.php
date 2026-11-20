<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

/**
 * Own-extension feature flags (DND, call waiting, forwarding, FMFM, device ring order). Not the admin PATCH.
 */
interface ExtensionSelfService
{
    /**
     * @return array<string, mixed>|null
     */
    public function snapshot(string $userId): ?array;

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function updateFeatures(string $userId, array $payload): array;
}
