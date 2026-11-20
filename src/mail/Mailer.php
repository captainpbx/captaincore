<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Mail;

interface Mailer
{
    /**
     * @param list<array{path: string, filename?: string, content_type?: string}> $attachments
     */
    public function send(
        string $to,
        string $subject,
        string $textBody,
        ?string $htmlBody = null,
        array $attachments = [],
    ): void;
}
