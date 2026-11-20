<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Storage;

use RuntimeException;

/**
 * SFTP via ext-ssh2 when available.
 * Auth: password and/or SSH private key (PEM content or filesystem path).
 */
final class SftpObjectStorage implements ObjectStorage
{
    /** @var resource */
    private $sftp;

    private readonly string $root;

    /** @var list<string> */
    private array $tempFiles = [];

    public function __construct(
        string $host,
        int $port,
        string $username,
        string $password = '',
        string $privateKey = '',
        string $root = '',
        string $publicKey = '',
        string $keyPassphrase = '',
    ) {
        if (!function_exists('ssh2_connect')) {
            throw new RuntimeException('PHP ssh2 extension is required for SFTP object storage');
        }
        if (trim($host) === '' || trim($username) === '') {
            throw new RuntimeException('SFTP host and username are required');
        }
        $conn = ssh2_connect($host, $port > 0 ? $port : 22);
        if ($conn === false) {
            throw new RuntimeException('SFTP connect failed');
        }
        $authed = false;
        $keyMaterial = trim($privateKey);
        if ($keyMaterial !== '') {
            $authed = $this->authWithKey($conn, $username, $keyMaterial, trim($publicKey), $keyPassphrase);
        }
        if (!$authed && $password !== '') {
            $authed = ssh2_auth_password($conn, $username, $password) === true;
        }
        if (!$authed) {
            $this->cleanupTemps();
            throw new RuntimeException('SFTP authentication failed (try SSH key or password)');
        }
        $sftp = ssh2_sftp($conn);
        if ($sftp === false) {
            $this->cleanupTemps();
            throw new RuntimeException('SFTP subsystem failed');
        }
        $this->sftp = $sftp;
        $this->root = rtrim($root, '/');
    }

    public function __destruct()
    {
        $this->cleanupTemps();
    }

    public function driverId(): string
    {
        return 'sftp';
    }

    public function put(string $key, string $body, string $contentType = 'application/octet-stream'): void
    {
        $path = $this->path($key);
        $this->mkdirp(dirname($path));
        $stream = fopen($this->sshPath($path), 'w');
        if ($stream === false) {
            throw new RuntimeException('SFTP open for write failed');
        }
        fwrite($stream, $body);
        fclose($stream);
    }

    public function get(string $key): string
    {
        $stream = fopen($this->sshPath($this->path($key)), 'r');
        if ($stream === false) {
            throw new RuntimeException('SFTP open for read failed');
        }
        $raw = stream_get_contents($stream);
        fclose($stream);
        if ($raw === false) {
            throw new RuntimeException('SFTP read failed');
        }

        return $raw;
    }

    public function delete(string $key): void
    {
        @unlink($this->sshPath($this->path($key)));
    }

    public function exists(string $key): bool
    {
        return is_file($this->sshPath($this->path($key)));
    }

    public function size(string $key): ?int
    {
        $path = $this->sshPath($this->path($key));
        if (!is_file($path)) {
            return null;
        }
        $n = @filesize($path);

        return $n === false ? null : (int) $n;
    }

    public function list(string $prefix = ''): array
    {
        return [];
    }

    /**
     * @param resource $conn
     */
    private function authWithKey($conn, string $username, string $privateKey, string $publicKey, string $passphrase): bool
    {
        $privPath = $this->materialToFile($privateKey, 'priv');
        if ($privPath === null) {
            return false;
        }
        $pubPath = null;
        if ($publicKey !== '') {
            $pubPath = $this->materialToFile($publicKey, 'pub');
        }
        if ($pubPath === null) {
            $sibling = $privPath . '.pub';
            if (is_file($sibling)) {
                $pubPath = $sibling;
            }
        }
        if ($pubPath === null) {
            throw new RuntimeException(
                'SSH public key required with private key (paste .pub contents, or place key.pub next to a key path)',
            );
        }

        return @ssh2_auth_pubkey_file($conn, $username, $pubPath, $privPath, $passphrase) === true;
    }

    private function materialToFile(string $material, string $kind): ?string
    {
        $material = str_replace(["\r\n", "\r"], "\n", $material);
        if (str_starts_with($material, '-----BEGIN') || str_contains($material, "\n")) {
            $path = tempnam(sys_get_temp_dir(), 'captain-vault-' . $kind . '-');
            if ($path === false) {
                return null;
            }
            if (file_put_contents($path, $material) === false) {
                @unlink($path);

                return null;
            }
            @chmod($path, 0600);
            $this->tempFiles[] = $path;

            return $path;
        }
        // Treat as filesystem path on the appliance.
        if (is_file($material) && is_readable($material)) {
            return $material;
        }

        return null;
    }

    private function cleanupTemps(): void
    {
        foreach ($this->tempFiles as $file) {
            @unlink($file);
        }
        $this->tempFiles = [];
    }

    private function path(string $key): string
    {
        $key = ltrim(str_replace('\\', '/', $key), '/');
        if ($key === '' || str_contains($key, '..')) {
            throw new RuntimeException('Invalid object key');
        }

        return ($this->root !== '' ? $this->root . '/' : '/') . $key;
    }

    private function sshPath(string $absolute): string
    {
        return 'ssh2.sftp://' . intval($this->sftp) . $absolute;
    }

    private function mkdirp(string $dir): void
    {
        $parts = explode('/', trim($dir, '/'));
        $cur = '';
        foreach ($parts as $part) {
            $cur .= '/' . $part;
            @ssh2_sftp_mkdir($this->sftp, $cur);
        }
    }
}
