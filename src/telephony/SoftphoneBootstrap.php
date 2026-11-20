<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

/**
 * SIP.js session bootstrap. Implemented by the webrtc module.
 */
interface SoftphoneBootstrap
{
    /**
     * @return array<string, mixed>
     */
    public function session(?string $extensionId = null): array;

    /**
     * Client reconnect/poll knobs from webrtc.json. No device provisioning.
     *
     * @return array<string, mixed>
     */
    public function clientLoad(): array;
}
