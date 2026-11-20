<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Mail;

/**
 * Fixed CaptainPBX test-mail content used by Captain CLI and Captain Bridge UI.
 */
final class MailTestMessage
{
    public const SUBJECT = 'CaptainPBX email test';

    public static function textBody(string $productName = 'CaptainPBX', string $sentAt = ''): string
    {
        $when = $sentAt !== '' ? $sentAt : gmdate('Y-m-d H:i:s') . ' UTC';

        return implode("\n", [
            'This is a test message from ' . $productName . '.',
            '',
            'If you received this email, SMTP delivery from the appliance is working.',
            'Sent at: ' . $when,
            '',
            '— CaptainPBX',
            '',
        ]);
    }

    public static function htmlBody(string $productName = 'CaptainPBX', string $sentAt = ''): string
    {
        $when = htmlspecialchars($sentAt !== '' ? $sentAt : gmdate('Y-m-d H:i:s') . ' UTC', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $name = htmlspecialchars($productName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return '<!DOCTYPE html><html><body style="font-family:sans-serif;color:#1a1a1a">'
            . '<p>This is a test message from <strong>' . $name . '</strong>.</p>'
            . '<p>If you received this email, SMTP delivery from the appliance is working.</p>'
            . '<p style="color:#666;font-size:0.9em">Sent at: ' . $when . '</p>'
            . '<p>— CaptainPBX</p>'
            . '</body></html>';
    }
}
