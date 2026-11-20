<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Telephony;

/**
 * Extensions sync mailbox enable/pin/email into the voicemail module.
 * Implemented by MailboxService - do not inject the module class from other modules.
 */
interface VoicemailMailboxPort
{
    /**
     * @param array{
     *     enabled?: bool,
     *     pin?: string,
     *     email?: string,
     *     email_mode?: string,
     *     attach_format?: string,
     *     attach?: bool,
     *     display_name?: string,
     *     touch_apply?: bool
     * } $opts
     */
    public function syncFromExtension(string $extensionId, array $opts): void;

    public function removeForExtension(string $extensionId): void;
}
