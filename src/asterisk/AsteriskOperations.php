<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Asterisk;

/**
 * Asterisk actions other modules may trigger. Implemented by the Asterisk module.
 */
interface AsteriskOperations
{
    /**
     * Raise or clear the Manager (AMI) connectivity alert.
     */
    public function syncConnectivityAlert(?bool $amiUp = null, ?bool $secretSet = null): void;

    /**
     * Run Sync & Apply outside an HTTP request.
     *
     * @param bool $keepFirewall leave the firewall alone unless the sound ports changed
     * @return array<string, mixed>
     */
    public function applyFromCli(bool $keepFirewall = false): array;
}
