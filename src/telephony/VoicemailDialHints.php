<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

/**
 * Enabled voicemail boxes for dialplan / PJSIP MWI compile.
 * Implemented by the voicemail module MailboxService.
 */
interface VoicemailDialHints
{
    /**
     * @return list<array{
     *     tenant_id: string,
     *     tenant_slug: string,
     *     extension_id: string,
     *     number: string,
     *     pin: string,
     *     display_name: string,
     *     max_messages: int,
     *     max_message_secs: int,
     *     options: array<string, mixed>
     * }>
     */
    public function enabledMailboxes(): array;
}
