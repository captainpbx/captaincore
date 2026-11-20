<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Mail;

/**
 * SMTP mailer for Captain Core (common).
 * encryption: none | starttls | tls (SMTPS).
 */
final class SmtpMailer implements Mailer
{
    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly string $from,
        private readonly string $username = '',
        private readonly string $password = '',
        private readonly bool $enabled = false,
        private readonly string $encryption = 'none',
        private readonly string $fromName = '',
    ) {
    }

    public function send(
        string $to,
        string $subject,
        string $textBody,
        ?string $htmlBody = null,
        array $attachments = [],
    ): void {
        if (!$this->enabled) {
            throw new \RuntimeException('Mail is disabled');
        }
        if (MailRoute::requiresProviderRelay(['host' => $this->host], $to)) {
            throw new \RuntimeException(MailRoute::INTERNET_NEEDS_RELAY);
        }
        if ($this->host === '' || $this->from === '') {
            throw new \RuntimeException('SMTP host and From address are required');
        }

        $enc = strtolower($this->encryption);
        if (!in_array($enc, ['none', 'starttls', 'tls'], true)) {
            $enc = 'none';
        }

        $errno = 0;
        $errstr = '';
        $remote = ($enc === 'tls' ? 'ssl://' : 'tcp://') . $this->host . ':' . $this->port;
        $context = stream_context_create([
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'allow_self_signed' => false,
            ],
        ]);
        $fp = @stream_socket_client(
            $remote,
            $errno,
            $errstr,
            15,
            STREAM_CLIENT_CONNECT,
            $context,
        );
        if ($fp === false) {
            throw new \RuntimeException('SMTP connect failed: ' . $errstr);
        }
        stream_set_timeout($fp, 15);
        $this->expect($fp, 220);
        $ehlo = $this->ehloName();
        $this->cmd($fp, 'EHLO ' . $ehlo);
        $this->expect($fp, 250);

        if ($enc === 'starttls') {
            $this->cmd($fp, 'STARTTLS');
            $this->expect($fp, 220);
            $crypto = stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            if ($crypto !== true) {
                fclose($fp);
                throw new \RuntimeException('SMTP STARTTLS failed');
            }
            $this->cmd($fp, 'EHLO ' . $ehlo);
            $this->expect($fp, 250);
        }

        if ($this->username !== '') {
            $this->cmd($fp, 'AUTH LOGIN');
            $this->expect($fp, 334);
            $this->cmd($fp, base64_encode($this->username));
            $this->expect($fp, 334);
            $this->cmd($fp, base64_encode($this->password));
            $this->expect($fp, 235);
        }

        $this->cmd($fp, 'MAIL FROM:<' . $this->from . '>');
        $this->expect($fp, 250);
        $this->cmd($fp, 'RCPT TO:<' . $to . '>');
        $this->expect($fp, 250);
        $this->cmd($fp, 'DATA');
        $this->expect($fp, 354);

        $fromHeader = $this->fromName !== ''
            ? $this->encodeHeader($this->fromName) . ' <' . $this->from . '>'
            : $this->from;

        $payload = $this->buildMime($fromHeader, $to, $subject, $textBody, $htmlBody, $attachments);
        fwrite($fp, $payload . ".\r\n");
        $this->expect($fp, 250);
        $this->cmd($fp, 'QUIT');
        fclose($fp);
    }

    /** @param resource $fp */
    private function cmd($fp, string $line): void
    {
        fwrite($fp, $line . "\r\n");
    }

    /** @param resource $fp */
    private function expect($fp, int $code): void
    {
        $line = '';
        while (($chunk = fgets($fp, 512)) !== false) {
            $line .= $chunk;
            if (isset($chunk[3]) && $chunk[3] === ' ') {
                break;
            }
        }
        if (!str_starts_with($line, (string) $code)) {
            throw new \RuntimeException('SMTP unexpected response: ' . trim($line));
        }
    }


    /**
     * @param list<array{path: string, filename?: string, content_type?: string}> $attachments
     */
    private function buildMime(
        string $fromHeader,
        string $to,
        string $subject,
        string $textBody,
        ?string $htmlBody,
        array $attachments,
    ): string {
        $safeText = str_replace("\n.", "\n..", $textBody);
        $safeHtml = $htmlBody !== null && $htmlBody !== '' ? str_replace("\n.", "\n..", $htmlBody) : null;

        if ($attachments === []) {
            if ($safeHtml !== null) {
                $boundary = 'captain_' . bin2hex(random_bytes(8));
                $headers = array_merge($this->commonHeaders($fromHeader, $to, $subject), [
                    'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
                ]);
                $body = '--' . $boundary . "\r\n"
                    . "Content-Type: text/plain; charset=UTF-8\r\n"
                    . "Content-Transfer-Encoding: 8bit\r\n\r\n"
                    . $safeText . "\r\n"
                    . '--' . $boundary . "\r\n"
                    . "Content-Type: text/html; charset=UTF-8\r\n"
                    . "Content-Transfer-Encoding: 8bit\r\n\r\n"
                    . $safeHtml . "\r\n"
                    . '--' . $boundary . "--\r\n";

                return implode("\r\n", $headers) . "\r\n\r\n" . $body;
            }
            $headers = array_merge($this->commonHeaders($fromHeader, $to, $subject), [
                'Content-Type: text/plain; charset=UTF-8',
                'Content-Transfer-Encoding: 8bit',
            ]);

            return implode("\r\n", $headers) . "\r\n\r\n" . $safeText . "\r\n";
        }

        $mixed = 'captain_mix_' . bin2hex(random_bytes(8));
        $headers = array_merge($this->commonHeaders($fromHeader, $to, $subject), [
            'Content-Type: multipart/mixed; boundary="' . $mixed . '"',
        ]);
        $parts = '';
        if ($safeHtml !== null) {
            $alt = 'captain_alt_' . bin2hex(random_bytes(8));
            $parts .= '--' . $mixed . "\r\n"
                . 'Content-Type: multipart/alternative; boundary="' . $alt . '"\r\n\r\n'
                . '--' . $alt . "\r\n"
                . "Content-Type: text/plain; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: 8bit\r\n\r\n"
                . $safeText . "\r\n"
                . '--' . $alt . "\r\n"
                . "Content-Type: text/html; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: 8bit\r\n\r\n"
                . $safeHtml . "\r\n"
                . '--' . $alt . "--\r\n";
        } else {
            $parts .= '--' . $mixed . "\r\n"
                . "Content-Type: text/plain; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: 8bit\r\n\r\n"
                . $safeText . "\r\n";
        }
        foreach ($attachments as $att) {
            $path = (string) ($att['path'] ?? '');
            if ($path === '' || !is_file($path) || !is_readable($path)) {
                continue;
            }
            $filename = (string) ($att['filename'] ?? basename($path));
            $ctype = (string) ($att['content_type'] ?? 'application/octet-stream');
            $data = base64_encode((string) file_get_contents($path));
            $parts .= '--' . $mixed . "\r\n"
                . 'Content-Type: ' . $ctype . '; name="' . $this->encodeHeader($filename) . '"\r\n'
                . "Content-Transfer-Encoding: base64\r\n"
                . 'Content-Disposition: attachment; filename="' . $this->encodeHeader($filename) . '"\r\n\r\n'
                . chunk_split($data)
                . "\r\n";
        }
        $parts .= '--' . $mixed . "--\r\n";

        return implode("\r\n", $headers) . "\r\n\r\n" . $parts;
    }

    /** @return list<string> */
    private function commonHeaders(string $fromHeader, string $to, string $subject): array
    {
        $host = $this->ehloName();

        return [
            'From: ' . $fromHeader,
            'To: ' . $to,
            'Date: ' . gmdate('D, d M Y H:i:s O'),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $host . '>',
            'Subject: ' . $this->encodeHeader($subject),
            'MIME-Version: 1.0',
        ];
    }

    private function ehloName(): string
    {
        $name = strtolower(trim((string) gethostname()));
        if ($name === '' || $name === 'localhost') {
            return 'captainpbx.local';
        }

        return $name;
    }

    private function encodeHeader(string $value): string
    {
        if (preg_match('/^[\x20-\x7E]*$/', $value)) {
            return $value;
        }

        return '=?UTF-8?B?' . base64_encode($value) . '?=';
    }
}
