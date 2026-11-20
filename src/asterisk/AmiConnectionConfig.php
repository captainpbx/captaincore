<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Asterisk;

/**
 * Platform AMI credentials for the CaptainPBX appliance client (not tenant CRM users).
 * Implemented by the asterisk module from stored settings + SecretBox.
 */
interface AmiConnectionConfig
{
    public function host(): string;

    public function port(): int;

    public function username(): string;

    /** Plain secret, or null when not configured. */
    public function secret(): ?string;

    /** When false, event pump stays idle (actions/ping still allowed). */
    public function eventsEnabled(): bool;

    public function isConfigured(): bool;
}
