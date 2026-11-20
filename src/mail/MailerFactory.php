<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Mail;

/** Builds Mailer instances from resolved settings. */
final class MailerFactory
{
    public static function create(
        bool $enabled,
        string $host,
        int $port,
        string $from,
        string $username,
        string $password,
        string $encryption = 'none',
        string $fromName = '',
    ): Mailer {
        if (!$enabled || $from === '') {
            return new NullMailer();
        }
        // Empty host means local Postfix (loopback). PHP-FPM cannot exec sendmail.
        if ($host === '') {
            $host = '127.0.0.1';
        }

        return new SmtpMailer(
            $host,
            $port,
            $from,
            $username,
            $password,
            true,
            $encryption,
            $fromName,
        );
    }
}
