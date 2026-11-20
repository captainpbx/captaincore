<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Mail;

/**
 * Local MTA (loopback Postfix) vs operator SMTP relay.
 *
 * Appliance PHP cannot use sendmail(1) (php-fpm disables proc_open). Local
 * injection is SMTP to 127.0.0.1:25. Direct MX from a typical appliance IP is
 * rejected by public providers - internet mail needs a relay (host, auth, and
 * a From address that provider allows). Envelope rewrite lives on Postfix
 * (system-agent mail.relay).
 */
final class MailRoute
{
    public const INTERNET_NEEDS_RELAY = 'Internet inboxes will not accept mail sent directly from this appliance. Save an SMTP relay in Captain Bridge → Email (host, port 587 STARTTLS or 465 TLS, username, password, and a From address the provider allows), then try again.';

    public static function isLocalMta(string $host): bool
    {
        $h = strtolower(trim($host));

        return $h === '' || $h === '127.0.0.1' || $h === 'localhost' || $h === '::1' || $h === 'sendmail';
    }

    public static function recipientDomain(string $to): string
    {
        $to = strtolower(trim($to));
        $at = strrpos($to, '@');
        if ($at === false) {
            return '';
        }

        return substr($to, $at + 1);
    }

    public static function isLocalRecipient(string $to): bool
    {
        $domain = self::recipientDomain($to);
        if ($domain === '') {
            return false;
        }
        if (in_array($domain, ['localhost', 'localhost.localdomain', 'localdomain', 'captainpbx.local'], true)) {
            return true;
        }
        $hostname = strtolower((string) gethostname());
        if ($hostname !== '' && ($domain === $hostname || $domain === $hostname . '.local')) {
            return true;
        }

        return false;
    }

    /**
     * True when this send would leave the appliance without an operator relay.
     *
     * @param array{host?: string} $cfg
     */
    public static function requiresProviderRelay(array $cfg, string $to): bool
    {
        $host = (string) ($cfg['host'] ?? '');

        return self::isLocalMta($host) && !self::isLocalRecipient($to);
    }
}
