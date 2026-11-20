<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Storage;

use InvalidArgumentException;
use RuntimeException;

final class ObjectStorageFactory
{
    /**
     * @param array<string, mixed> $config driver-specific settings
     */
    public function create(string $driver, array $config): ObjectStorage
    {
        return match ($driver) {
            'local' => new LocalObjectStorage((string) ($config['root'] ?? '')),
            's3_compatible', 's3' => new S3CompatibleObjectStorage(
                endpoint: (string) ($config['endpoint'] ?? ''),
                bucket: (string) ($config['bucket'] ?? ''),
                region: (string) ($config['region'] ?? 'us-east-1'),
                accessKey: (string) ($config['access_key'] ?? ''),
                secretKey: (string) ($config['secret'] ?? ''),
                prefix: (string) ($config['prefix'] ?? ''),
            ),
            'sftp' => new SftpObjectStorage(
                host: (string) ($config['host'] ?? ''),
                port: (int) ($config['port'] ?? 22),
                username: (string) ($config['username'] ?? 'root'),
                password: (string) ($config['password'] ?? ''),
                privateKey: (string) ($config['private_key'] ?? $config['private_key_path'] ?? ''),
                root: (string) ($config['root'] ?? ''),
                publicKey: (string) ($config['public_key'] ?? $config['public_key_path'] ?? ''),
                keyPassphrase: (string) ($config['key_passphrase'] ?? ''),
            ),
            default => throw new InvalidArgumentException('Unknown object storage driver: ' . $driver),
        };
    }
}
