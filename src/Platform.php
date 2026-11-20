<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore;

/**
 * Product identity and the runtime contract reported by the status endpoint.
 */
final class Platform
{
    public const NAME = 'CaptainPBX';
    public const PHASE = 'phase-16';
    public const PHP_MIN = '8.4.0';
    public const RUNTIME_USER = 'captain';
    public const ASTERISK_USER = 'asterisk';
    public const ASTERISK_LTS = '22';
    public const PHP_FOUNDATION = 'symfony';

    public function name(): string
    {
        return self::NAME;
    }

    public function phase(): string
    {
        return self::PHASE;
    }

    public function runtimeUser(): string
    {
        return self::RUNTIME_USER;
    }

    public function asteriskUser(): string
    {
        return self::ASTERISK_USER;
    }

    public function asteriskLts(): string
    {
        return self::ASTERISK_LTS;
    }

    public function phpFoundation(): string
    {
        return self::PHP_FOUNDATION;
    }

    public function phpMeetsContract(): bool
    {
        return PHP_VERSION_ID >= 80400;
    }

    /**
     * @return list<string>
     */
    public function stack(): array
    {
        return [
            'php-8.4',
            'symfony',
            'react-vite-typescript',
            'mariadb',
            'redis',
            'nginx',
            'asterisk-22-pjsip',
            'systemd',
            'runtime-user-captain',
        ];
    }
}
