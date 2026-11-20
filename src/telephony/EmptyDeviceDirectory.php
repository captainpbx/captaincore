<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

final class EmptyDeviceDirectory implements DeviceDirectory
{
    public function forExtension(string $extensionId): array
    {
        return [];
    }

    public function provisionPrimary(string $extensionId, string $number, array $opts = []): array
    {
        return [
            'id' => '',
            'endpoint' => '',
            'type' => 'desk_phone',
            'transport' => 'udp',
            'sip_secret' => '',
            'registered' => false,
        ];
    }

    public function updatePrimary(string $extensionId, array $opts): void
    {
    }

    public function rotatePrimarySecret(string $extensionId): array
    {
        return ['sip_secret' => ''];
    }

    public function setPrimarySecret(string $extensionId, string $plain): array
    {
        return ['sip_secret' => $plain];
    }

    public function revealPrimarySecret(string $extensionId): array
    {
        return ['sip_secret' => '', 'endpoint' => ''];
    }

    public function deleteForExtension(string $extensionId): void
    {
    }

    public function syncRegistrations(): void
    {
    }

    public function compileDialEndpoints(): array
    {
        return [];
    }

    public function ensureWebrtc(string $extensionId, string $number, bool $revealSecret = false, array $opts = []): array
    {
        return [
            'device' => [
                'id' => '',
                'extension_id' => $extensionId,
                'type' => 'webrtc',
                'label' => 'Browser phone',
                'endpoint' => '',
                'transport' => 'ws',
                'sip_secret' => $revealSecret ? '' : null,
                'registered' => false,
                'enabled' => true,
            ],
            'created' => false,
            'sip_secret' => '',
        ];
    }
}
