<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security\ApiToken;

use CaptainPbx\CaptainCore\Database\Clock;
use CaptainPbx\CaptainCore\Security\AuthenticationException;

/**
 * Minimal HS256 JWT (no external JWT library). Claims are JSON-safe arrays.
 */
final class JwtService
{
    public function __construct(
        private readonly string $appSecret,
        private readonly Clock $clock,
        private readonly int $accessTtlSeconds = 3600,
    ) {
        if ($this->appSecret === '') {
            throw new \RuntimeException('APP_SECRET is required for JwtService');
        }
    }

    public function accessTtlSeconds(): int
    {
        return $this->accessTtlSeconds;
    }

    /**
     * @param array<string, mixed> $claims
     */
    public function issue(array $claims): string
    {
        $now = $this->clock->now()->getTimestamp();
        $payload = array_merge($claims, [
            'iat' => $now,
            'exp' => $now + $this->accessTtlSeconds,
        ]);
        $header = $this->b64(['alg' => 'HS256', 'typ' => 'JWT']);
        $body = $this->b64($payload);
        $sig = $this->sign($header . '.' . $body);

        return $header . '.' . $body . '.' . $sig;
    }

    /**
     * @return array<string, mixed>
     */
    public function parse(string $jwt): array
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            throw new AuthenticationException('Invalid access token');
        }
        [$header, $body, $sig] = $parts;
        if (!hash_equals($this->sign($header . '.' . $body), $sig)) {
            throw new AuthenticationException('Invalid access token signature');
        }
        $payload = json_decode($this->ub64($body), true);
        if (!is_array($payload)) {
            throw new AuthenticationException('Invalid access token payload');
        }
        $exp = (int) ($payload['exp'] ?? 0);
        if ($exp < $this->clock->now()->getTimestamp()) {
            throw new AuthenticationException('token_expired');
        }

        return $payload;
    }

    /** @param array<string, mixed> $data */
    private function b64(array $data): string
    {
        return rtrim(strtr(base64_encode(json_encode($data, JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
    }

    private function ub64(string $data): string
    {
        $remainder = strlen($data) % 4;
        if ($remainder > 0) {
            $data .= str_repeat('=', 4 - $remainder);
        }
        $raw = base64_decode(strtr($data, '-_', '+/'), true);
        if (!is_string($raw)) {
            throw new AuthenticationException('Invalid access token encoding');
        }

        return $raw;
    }

    private function sign(string $input): string
    {
        return rtrim(strtr(base64_encode(hash_hmac('sha256', $input, $this->appSecret, true)), '+/', '-_'), '=');
    }
}
