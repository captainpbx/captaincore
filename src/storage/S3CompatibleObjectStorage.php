<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Storage;

use RuntimeException;

/**
 * SigV4 S3 / S3-compatible client (curl). Adapted from recordings cloud client.
 */
final class S3CompatibleObjectStorage implements ObjectStorage
{
    public function __construct(
        private readonly string $endpoint,
        private readonly string $bucket,
        private readonly string $region,
        private readonly string $accessKey,
        private readonly string $secretKey,
        private readonly string $prefix = '',
    ) {
        if (trim($this->bucket) === '' || trim($this->accessKey) === '' || trim($this->secretKey) === '') {
            throw new RuntimeException('S3 storage requires bucket, access_key, and secret');
        }
    }

    public function driverId(): string
    {
        return 's3_compatible';
    }

    public function put(string $key, string $body, string $contentType = 'application/octet-stream'): void
    {
        $ok = $this->request('PUT', $this->objectKey($key), $body, $contentType);
        if ($ok === null) {
            throw new RuntimeException('S3 PUT failed for ' . $key);
        }
    }

    public function get(string $key): string
    {
        $body = $this->request('GET', $this->objectKey($key));
        if ($body === null) {
            throw new RuntimeException('S3 GET failed for ' . $key);
        }

        return $body;
    }

    public function delete(string $key): void
    {
        $this->request('DELETE', $this->objectKey($key));
    }

    public function exists(string $key): bool
    {
        return $this->size($key) !== null;
    }

    public function size(string $key): ?int
    {
        $url = $this->objectUrl($this->objectKey($key));
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['host'])) {
            return null;
        }
        $host = (string) $parts['host'];
        $path = (string) ($parts['path'] ?? '/');
        $query = (string) ($parts['query'] ?? '');
        $amzDate = gmdate('Ymd\THis\Z');
        $date = substr($amzDate, 0, 8);
        $payloadHash = hash('sha256', '');
        $headers = [
            'host' => $host,
            'x-amz-content-sha256' => $payloadHash,
            'x-amz-date' => $amzDate,
        ];
        ksort($headers);
        $signed = implode(';', array_keys($headers));
        $canonicalHeaders = '';
        foreach ($headers as $name => $value) {
            $canonicalHeaders .= $name . ':' . $value . "\n";
        }
        $canonical = "HEAD\n" . $path . "\n" . $query . "\n" . $canonicalHeaders . "\n" . $signed . "\n" . $payloadHash;
        $scope = $date . '/' . $this->region . '/s3/aws4_request';
        $stringToSign = "AWS4-HMAC-SHA256\n" . $amzDate . "\n" . $scope . "\n" . hash('sha256', $canonical);
        $kDate = hash_hmac('sha256', $date, 'AWS4' . $this->secretKey, true);
        $kRegion = hash_hmac('sha256', $this->region, $kDate, true);
        $kService = hash_hmac('sha256', 's3', $kRegion, true);
        $kSigning = hash_hmac('sha256', 'aws4_request', $kService, true);
        $signature = hash_hmac('sha256', $stringToSign, $kSigning);
        $auth = 'AWS4-HMAC-SHA256 Credential=' . $this->accessKey . '/' . $scope
            . ', SignedHeaders=' . $signed . ', Signature=' . $signature;
        $curlHeaders = ['Authorization: ' . $auth];
        foreach ($headers as $name => $value) {
            if ($name === 'host') {
                continue;
            }
            $curlHeaders[] = $name . ': ' . $value;
        }
        $ch = curl_init($url);
        if ($ch === false) {
            return null;
        }
        curl_setopt_array($ch, [
            CURLOPT_NOBODY => true,
            CURLOPT_CUSTOMREQUEST => 'HEAD',
            CURLOPT_HTTPHEADER => $curlHeaders,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HEADER => true,
        ]);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $len = curl_getinfo($ch, CURLINFO_CONTENT_LENGTH_DOWNLOAD);
        curl_close($ch);
        if ($code < 200 || $code >= 300) {
            return null;
        }
        if (is_float($len) || is_int($len)) {
            $n = (int) $len;
            if ($n >= 0) {
                return $n;
            }
        }
        if (is_string($raw) && preg_match('/^Content-Length:\s*(\d+)/mi', $raw, $m)) {
            return (int) $m[1];
        }

        return null;
    }

    public function list(string $prefix = ''): array
    {
        // Minimal ListObjectsV2 for COMPLETE discovery; returns keys only.
        $fullPrefix = $this->objectKey($prefix);
        $query = 'list-type=2&prefix=' . rawurlencode($fullPrefix);
        $url = $this->bucketUrl() . '?' . $query;
        $xml = $this->requestUrl('GET', $url);
        if ($xml === null) {
            return [];
        }
        $out = [];
        if (preg_match_all('#<Key>([^<]+)</Key>#', $xml, $m)) {
            $base = trim($this->prefix, '/');
            foreach ($m[1] as $key) {
                $key = html_entity_decode($key, ENT_XML1);
                if ($base !== '' && str_starts_with($key, $base . '/')) {
                    $key = substr($key, strlen($base) + 1);
                }
                $out[] = $key;
            }
        }

        return $out;
    }

    private function objectKey(string $key): string
    {
        $key = ltrim($key, '/');
        $prefix = trim($this->prefix, '/');

        return $prefix !== '' ? $prefix . '/' . $key : $key;
    }

    private function bucketUrl(): string
    {
        $bucket = trim($this->bucket);
        $endpoint = rtrim(trim($this->endpoint), '/');
        if ($endpoint !== '') {
            return $endpoint . '/' . rawurlencode($bucket);
        }

        return 'https://' . $bucket . '.s3.' . $this->region . '.amazonaws.com';
    }

    private function objectUrl(string $objectKey): string
    {
        $enc = implode('/', array_map('rawurlencode', explode('/', $objectKey)));

        return $this->bucketUrl() . '/' . $enc;
    }

    private function request(string $method, string $objectKey, string $body = '', string $contentType = ''): ?string
    {
        return $this->requestUrl($method, $this->objectUrl($objectKey), $body, $contentType);
    }

    private function requestUrl(string $method, string $url, string $body = '', string $contentType = ''): ?string
    {
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['host'])) {
            return null;
        }
        $host = (string) $parts['host'];
        $path = (string) ($parts['path'] ?? '/');
        $query = (string) ($parts['query'] ?? '');
        $amzDate = gmdate('Ymd\THis\Z');
        $date = substr($amzDate, 0, 8);
        $payloadHash = hash('sha256', $body);
        $headers = [
            'host' => $host,
            'x-amz-content-sha256' => $payloadHash,
            'x-amz-date' => $amzDate,
        ];
        if ($contentType !== '' && ($method === 'PUT' || $method === 'POST')) {
            $headers['content-type'] = $contentType;
        }
        ksort($headers);
        $signed = implode(';', array_keys($headers));
        $canonicalHeaders = '';
        foreach ($headers as $name => $value) {
            $canonicalHeaders .= $name . ':' . $value . "\n";
        }
        $canonical = $method . "\n" . $path . "\n" . $query . "\n" . $canonicalHeaders . "\n" . $signed . "\n" . $payloadHash;
        $scope = $date . '/' . $this->region . '/s3/aws4_request';
        $stringToSign = "AWS4-HMAC-SHA256\n" . $amzDate . "\n" . $scope . "\n" . hash('sha256', $canonical);
        $kDate = hash_hmac('sha256', $date, 'AWS4' . $this->secretKey, true);
        $kRegion = hash_hmac('sha256', $this->region, $kDate, true);
        $kService = hash_hmac('sha256', 's3', $kRegion, true);
        $kSigning = hash_hmac('sha256', 'aws4_request', $kService, true);
        $signature = hash_hmac('sha256', $stringToSign, $kSigning);
        $auth = 'AWS4-HMAC-SHA256 Credential=' . $this->accessKey . '/' . $scope
            . ', SignedHeaders=' . $signed . ', Signature=' . $signature;
        $curlHeaders = ['Authorization: ' . $auth];
        foreach ($headers as $name => $value) {
            if ($name === 'host') {
                continue;
            }
            $curlHeaders[] = $name . ': ' . $value;
        }
        $ch = curl_init($url);
        if ($ch === false) {
            return null;
        }
        $opts = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $curlHeaders,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 60,
        ];
        if ($method === 'PUT' || $method === 'POST') {
            $opts[CURLOPT_POSTFIELDS] = $body;
        }
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (!is_string($raw) || $code < 200 || $code >= 300) {
            return $method === 'DELETE' && ($code === 204 || $code === 404) ? '' : null;
        }

        return $raw;
    }
}
