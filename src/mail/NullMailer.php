<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Mail;

/** No-op mailer when SMTP is disabled (dev / tests). */
final class NullMailer implements Mailer
{
    public function send(
        string $to,
        string $subject,
        string $textBody,
        ?string $htmlBody = null,
        array $attachments = [],
    ): void {
        // Intentionally empty.
    }
}
