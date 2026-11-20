<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Presence;

use CaptainPbx\CaptainCore\Asterisk\AmiClient;
use CaptainPbx\CaptainCore\Asterisk\EndpointName;

/**
 * Portal presence → Custom DeviceState.
 *
 * Hint aggregation keeps the higher-ranked device state (INVALID 0 … RINGINUSE 8).
 * UNAVAILABLE loses to a registered idle PJSIP contact (NOT_INUSE), so away/offline
 * would leave BLF lamps idle. ONHOLD ranks above NOT_INUSE and still means
 * “do not ring” in dialplan. DND uses INUSE (busy lamp). BUSY stays BUSY.
 * Available is NOT_INUSE so in-call PJSIP state can drive the lamp.
 */
final class AmiPresenceTelephony implements PresenceTelephony
{
    private const MAP = [
        'available' => 'NOT_INUSE',
        'away' => 'ONHOLD',
        'busy' => 'BUSY',
        'dnd' => 'INUSE',
        'offline' => 'ONHOLD',
    ];

    public function __construct(
        private readonly AmiClient $ami,
    ) {
    }

    public function publishDeviceState(string $tenantSlug, string $extensionNumber, string $state): void
    {
        $amiState = self::MAP[$state] ?? 'NOT_INUSE';
        $device = EndpointName::presenceDevice($tenantSlug, $extensionNumber);
        $this->ami->setCustomDeviceState($device, $amiState);
    }
}
