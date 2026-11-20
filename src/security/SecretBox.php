<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security;

use RuntimeException;

/**
 * AES-256-GCM box for SIP/AMI/ARI secrets. Never log plaintext or ciphertext dumps of secrets.
 */
final class SecretBox
{
    public const PREFIX = 'enc:v1:';

    /** @var list<string> Current pepper first; legacy peppers for secrets encrypted before rename. */
    private const PEPPERS = [
        'captain-secret-box',
        'legacy-secret-box',
    ];

    public function __construct(
        private readonly string $appSecret,
    ) {
        if ($this->appSecret === '') {
            throw new RuntimeException('APP_SECRET is required for SecretBox');
        }
    }

    public function encrypt(string $plain): string
    {
        $key = $this->key(self::PEPPERS[0]);
        $nonce = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);
        if ($cipher === false || $tag === '') {
            throw new RuntimeException('Encryption failed');
        }

        return self::PREFIX . base64_encode($nonce . $tag . $cipher);
    }

    public function decrypt(string $payload): string
    {
        if (!str_starts_with($payload, self::PREFIX)) {
            throw new RuntimeException('Not an encrypted secret');
        }
        $raw = base64_decode(substr($payload, strlen(self::PREFIX)), true);
        if (!is_string($raw) || strlen($raw) < 29) {
            throw new RuntimeException('Invalid secret payload');
        }
        $nonce = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $cipher = substr($raw, 28);
        foreach (self::PEPPERS as $pepper) {
            $plain = openssl_decrypt($cipher, 'aes-256-gcm', $this->key($pepper), OPENSSL_RAW_DATA, $nonce, $tag);
            if ($plain !== false) {
                return $plain;
            }
        }

        throw new RuntimeException('Decryption failed');
    }

    public function isEncrypted(string $value): bool
    {
        return str_starts_with($value, self::PREFIX);
    }

    private function key(string $pepper): string
    {
        return hash('sha256', $this->appSecret . '|' . $pepper, true);
    }
}
