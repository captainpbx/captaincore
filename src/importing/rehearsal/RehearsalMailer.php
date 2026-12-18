<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Importing\Rehearsal;

use CaptainPbx\CaptainCore\Importing\Rehearsal;
use CaptainPbx\CaptainCore\Mail\Mailer;

final class RehearsalMailer implements Mailer
{
    public function __construct(
        private readonly Mailer $inner,
        private readonly Rehearsal $rehearsal,
    ) {
    }

    public function send(string $to, string $subject, string $textBody, ?string $htmlBody = null, array $attachments = []): void
    {
        if ($this->rehearsal->active()) {
            // The subject only: addresses are personal data.
            $this->rehearsal->hold('mail', $subject);

            return;
        }
        $this->inner->send($to, $subject, $textBody, $htmlBody, $attachments);
    }
}
