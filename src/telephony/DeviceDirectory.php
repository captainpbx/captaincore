<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

/**
 * Extensions talk to devices through this port.
 */
interface DeviceDirectory
{
    /**
     * @return list<array<string, mixed>>
     */
    public function forExtension(string $extensionId): array;

    /**
     * Create the first SIP endpoint for an extension. Returns sip_secret once.
     *
     * @param array<string, mixed> $opts
     * @return array<string, mixed>
     */
    public function provisionPrimary(string $extensionId, string $number, array $opts = []): array;

    /**
     * @param array<string, mixed> $opts
     */
    public function updatePrimary(string $extensionId, array $opts): void;

    /**
     * @return array<string, mixed>
     */
    public function rotatePrimarySecret(string $extensionId): array;

    /**
     * Set a custom primary device SIP secret for an existing extension.
     *
     * @return array<string, mixed>
     */
    public function setPrimarySecret(string $extensionId, string $plain): array;

    /**
     * Decrypt and return the primary device SIP secret for an existing extension.
     *
     * @return array<string, mixed>
     */
    public function revealPrimarySecret(string $extensionId): array;

    public function deleteForExtension(string $extensionId): void;

    public function syncRegistrations(): void;

    /**
     * Enabled SIP endpoints for dialplan compilers (no secrets).
     *
     * @return list<array{tenant_id: string, tenant_slug: string, extension_id: string, endpoint: string}>
     */
    public function compileDialEndpoints(): array;

    /**
     * Ensure a WebRTC (browser) device exists for the extension. Creates if missing.
     * Returns public device row; includes sip_secret when $revealSecret is true.
     *
     * @param array<string, mixed> $opts
     * @return array{device: array<string, mixed>, created: bool, sip_secret?: string}
     */
    public function ensureWebrtc(string $extensionId, string $number, bool $revealSecret = false, array $opts = []): array;
}
