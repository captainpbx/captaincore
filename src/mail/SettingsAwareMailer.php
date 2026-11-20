<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Mail;

/**
 * Resolves SMTP settings on each send (UI changes apply without FPM restart).
 */
final class SettingsAwareMailer implements Mailer
{
    public function __construct(
        private readonly MailSettingsStore $store,
    ) {
    }

    public function send(
        string $to,
        string $subject,
        string $textBody,
        ?string $htmlBody = null,
        array $attachments = [],
    ): void {
        $cfg = $this->store->resolve();
        if (MailRoute::requiresProviderRelay($cfg, $to)) {
            throw new \RuntimeException(MailRoute::INTERNET_NEEDS_RELAY);
        }
        $this->store->createMailer()->send($to, $subject, $textBody, $htmlBody, $attachments);
    }
}
