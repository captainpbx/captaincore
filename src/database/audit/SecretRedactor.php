<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database\Audit;

final class SecretRedactor
{
    private const SENSITIVE = '/password|secret|token|credential|passwd|auth_key|sip_secret/i';

    /**
     * @param array<string, mixed>|null $row
     * @return array<string, mixed>|null
     */
    public static function row(?array $row): ?array
    {
        if ($row === null) {
            return null;
        }
        $out = [];
        foreach ($row as $key => $value) {
            $out[$key] = preg_match(self::SENSITIVE, (string) $key) === 1 ? '[redacted]' : $value;
        }

        return $out;
    }
}
