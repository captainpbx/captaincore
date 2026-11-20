<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

/**
 * Active extensions for dialplan compile (including virtual / no-device numbers).
 * Implemented by the extensions module - devices must not import ExtensionService.
 */
interface ExtensionDialHints
{
    /**
     * @return list<array{
     *     tenant_id: string,
     *     tenant_slug: string,
     *     number: string,
     *     ring_timeout: int,
     *     status: string,
     *     fwd_always: string,
     *     fwd_busy: string,
     *     fwd_noanswer: string,
     *     fwd_unavailable: string,
     *     dnd: bool,
     *     call_waiting: bool,
     *     fmfm_enabled: bool,
     *     fmfm_strategy: string,
     *     fmfm_list: string,
     *     device_ring_mode: string,
     *     device_ring_order: string,
     *     device_ring_delay: int,
     *     record_inbound: string,
     *     record_outbound: string
     * }>
     */
    public function dialableExtensions(): array;
}
