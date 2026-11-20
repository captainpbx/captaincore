<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Mail;

use CaptainPbx\CaptainCore\Database\Repository\RecordsFactory;
use CaptainPbx\CaptainCore\Database\Validation\ValidationException;
use CaptainPbx\CaptainCore\Security\SecretBox;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Appliance SMTP settings (settings_mail) with CAPTAIN_MAIL_* env fallback.
 * Default (no DB row): local Postfix on 127.0.0.1:25. Internet inboxes need a
 * provider relay saved in Captain Bridge. SettingsAwareMailer re-resolves each send.
 * Password is stored encrypted; API never returns plaintext.
 */
final class MailSettingsStore
{
    private const DEFAULT_HOST = '127.0.0.1';
    private const DEFAULT_PORT = 25;
    private const DEFAULT_FROM = 'noreply@captainpbx.local';
    private const DEFAULT_ENCRYPTION = 'none';

    public function __construct(
        private readonly RecordsFactory $factory,
        private readonly SecretBox $secrets,
        private readonly bool $envEnabled = true,
        private readonly string $envHost = self::DEFAULT_HOST,
        private readonly int $envPort = self::DEFAULT_PORT,
        private readonly string $envFrom = self::DEFAULT_FROM,
        private readonly string $envUser = '',
        private readonly string $envPassword = '',
        private readonly string $envEncryption = self::DEFAULT_ENCRYPTION,
        private readonly string $envFromName = 'CaptainPBX',
    ) {
    }

    /**
     * Public view for UI/API (no secrets).
     *
     * @return array<string, mixed>
     */
    public function publicConfig(): array
    {
        $row = $this->row();
        $cfg = $this->merge($row);

        return [
            'enabled' => $cfg['enabled'],
            'host' => $cfg['host'],
            'port' => $cfg['port'],
            'encryption' => $cfg['encryption'],
            'from_address' => $cfg['from_address'],
            'from_name' => $cfg['from_name'],
            'username' => $cfg['username'],
            'password_set' => $cfg['password'] !== '',
            'source' => $row !== null ? 'database' : 'env',
            'defaults' => [
                'host' => self::DEFAULT_HOST,
                'port' => self::DEFAULT_PORT,
                'encryption' => self::DEFAULT_ENCRYPTION,
                'from_address' => self::DEFAULT_FROM,
                'from_name' => 'CaptainPBX',
                'enabled' => true,
            ],
        ];
    }

    /**
     * Resolved transport settings including decrypted password.
     *
     * @return array{
     *   enabled: bool,
     *   host: string,
     *   port: int,
     *   encryption: string,
     *   from_address: string,
     *   from_name: string,
     *   username: string,
     *   password: string
     * }
     */
    public function resolve(): array
    {
        return $this->merge($this->row());
    }

    public function createMailer(): Mailer
    {
        $cfg = $this->resolve();

        return MailerFactory::create(
            $cfg['enabled'],
            $cfg['host'],
            $cfg['port'],
            $cfg['from_address'],
            $cfg['username'],
            $cfg['password'],
            $cfg['encryption'],
            $cfg['from_name'],
        );
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function save(array $payload): array
    {
        $existing = $this->row();
        $enabled = array_key_exists('enabled', $payload)
            ? (bool) $payload['enabled']
            : (bool) ($existing['enabled'] ?? $this->envEnabled);
        $host = array_key_exists('host', $payload)
            ? trim((string) $payload['host'])
            : (string) ($existing['host'] ?? ($this->envHost !== '' ? $this->envHost : '127.0.0.1'));
        $port = array_key_exists('port', $payload)
            ? (int) $payload['port']
            : (int) ($existing['port'] ?? ($this->envPort > 0 ? $this->envPort : 25));
        $encryption = array_key_exists('encryption', $payload)
            ? strtolower(trim((string) $payload['encryption']))
            : (string) ($existing['encryption'] ?? ($this->envEncryption !== '' ? $this->envEncryption : 'none'));
        $fromAddress = array_key_exists('from_address', $payload)
            ? trim((string) $payload['from_address'])
            : (string) ($existing['from_address'] ?? $this->envFrom);
        $fromName = array_key_exists('from_name', $payload)
            ? trim((string) $payload['from_name'])
            : (string) ($existing['from_name'] ?? $this->envFromName);
        $username = array_key_exists('username', $payload)
            ? trim((string) $payload['username'])
            : (string) ($existing['username'] ?? $this->envUser);

        if ($host === '') {
            throw new ValidationException(['host' => ['required']]);
        }
        if ($port < 1 || $port > 65535) {
            throw new ValidationException(['port' => ['invalid']]);
        }
        if (!in_array($encryption, ['none', 'starttls', 'tls'], true)) {
            throw new ValidationException(['encryption' => ['invalid']]);
        }
        if ($enabled && ($fromAddress === '' || !filter_var($fromAddress, FILTER_VALIDATE_EMAIL))) {
            throw new ValidationException(['from_address' => ['invalid']]);
        }
        if ($fromAddress !== '' && !filter_var($fromAddress, FILTER_VALIDATE_EMAIL)) {
            throw new ValidationException(['from_address' => ['invalid']]);
        }

        $passwordEnc = $existing['password_enc'] ?? null;
        if (array_key_exists('password', $payload)) {
            $plain = is_string($payload['password']) ? $payload['password'] : '';
            if ($plain !== '') {
                $passwordEnc = $this->secrets->encrypt($plain);
            } elseif (!empty($payload['clear_password'])) {
                $passwordEnc = null;
            }
        }

        $row = [
            'enabled' => $enabled,
            'host' => $host,
            'port' => $port,
            'encryption' => $encryption,
            'from_address' => $fromAddress !== '' ? $fromAddress : null,
            'from_name' => $fromName !== '' ? $fromName : null,
            'username' => $username !== '' ? $username : null,
            'password_enc' => $passwordEnc,
        ];

        $records = $this->factory->system('settings_mail');
        if ($existing === null) {
            $records->insert($row);
        } else {
            $records->update((string) $existing['id'], $row);
        }

        return $this->publicConfig();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function row(): ?array
    {
        try {
            $all = $this->factory->system('settings_mail')->all();
        } catch (\Throwable) {
            return null;
        }

        $row = $all[0] ?? null;

        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string, mixed>|null $row
     * @return array{
     *   enabled: bool,
     *   host: string,
     *   port: int,
     *   encryption: string,
     *   from_address: string,
     *   from_name: string,
     *   username: string,
     *   password: string
     * }
     */
    private function merge(?array $row): array
    {
        if ($row !== null) {
            $password = '';
            if (is_string($row['password_enc'] ?? null) && $row['password_enc'] !== '') {
                try {
                    $password = $this->secrets->decrypt((string) $row['password_enc']);
                } catch (\Throwable) {
                    $password = '';
                }
            }
            $host = trim((string) ($row['host'] ?? ''));
            $from = trim((string) ($row['from_address'] ?? ''));
            $enc = strtolower(trim((string) ($row['encryption'] ?? self::DEFAULT_ENCRYPTION)));
            if (!in_array($enc, ['none', 'starttls', 'tls'], true)) {
                $enc = self::DEFAULT_ENCRYPTION;
            }
            $port = (int) ($row['port'] ?? self::DEFAULT_PORT);

            return [
                'enabled' => (bool) ($row['enabled'] ?? false),
                'host' => $host !== '' ? $host : self::DEFAULT_HOST,
                'port' => $port > 0 ? $port : self::DEFAULT_PORT,
                'encryption' => $enc,
                'from_address' => $from !== '' ? $from : self::DEFAULT_FROM,
                'from_name' => (string) ($row['from_name'] ?? ''),
                'username' => (string) ($row['username'] ?? ''),
                'password' => $password,
            ];
        }

        $enc = $this->envEncryption !== '' ? strtolower($this->envEncryption) : self::DEFAULT_ENCRYPTION;
        if (!in_array($enc, ['none', 'starttls', 'tls'], true)) {
            $enc = self::DEFAULT_ENCRYPTION;
        }
        $from = trim($this->envFrom);

        return [
            'enabled' => $this->envEnabled,
            'host' => $this->envHost !== '' ? $this->envHost : self::DEFAULT_HOST,
            'port' => $this->envPort > 0 ? $this->envPort : self::DEFAULT_PORT,
            'encryption' => $enc,
            'from_address' => $from !== '' ? $from : self::DEFAULT_FROM,
            'from_name' => $this->envFromName !== '' ? $this->envFromName : 'CaptainPBX',
            'username' => $this->envUser,
            'password' => $this->envPassword,
        ];
    }
}
