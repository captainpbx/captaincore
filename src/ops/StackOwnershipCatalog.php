<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Ops;

/**
 * Expected owners for appliance paths. Recursive chown of / is never allowed.
 */
final class StackOwnershipCatalog
{
    /**
     * @return list<array{path: string, user: string, group: string, recursive: bool}>
     */
    public function rules(): array
    {
        $app = $this->appRoot();
        $data = $this->dataRoot();

        return [
            ['path' => $app, 'user' => 'captain', 'group' => 'captain', 'recursive' => true],
            ['path' => $data, 'user' => 'captain', 'group' => 'captain', 'recursive' => true],
            ['path' => '/var/lib/captainpbx', 'user' => 'captain', 'group' => 'captain', 'recursive' => true],
            ['path' => '/var/log/captainpbx', 'user' => 'captain', 'group' => 'captain', 'recursive' => true],
            ['path' => '/var/spool/captainpbx', 'user' => 'captain', 'group' => 'captain', 'recursive' => true],
            ['path' => '/etc/captainpbx', 'user' => 'captain', 'group' => 'captain', 'recursive' => true],
            ['path' => '/run/captainpbx', 'user' => 'root', 'group' => 'captain', 'recursive' => false],
            ['path' => '/var/www/captainpbx', 'user' => 'www-data', 'group' => 'www-data', 'recursive' => true],
            ['path' => '/var/log/nginx', 'user' => 'www-data', 'group' => 'adm', 'recursive' => true],
            ['path' => '/run/php', 'user' => 'www-data', 'group' => 'www-data', 'recursive' => false],
            ['path' => '/etc/asterisk', 'user' => 'asterisk', 'group' => 'asterisk', 'recursive' => true],
            ['path' => '/var/lib/asterisk', 'user' => 'asterisk', 'group' => 'asterisk', 'recursive' => true],
            ['path' => '/var/spool/asterisk', 'user' => 'asterisk', 'group' => 'asterisk', 'recursive' => true],
            ['path' => '/var/log/asterisk', 'user' => 'asterisk', 'group' => 'asterisk', 'recursive' => true],
            ['path' => '/run/asterisk', 'user' => 'asterisk', 'group' => 'asterisk', 'recursive' => true],
            ['path' => '/usr/lib/asterisk', 'user' => 'asterisk', 'group' => 'asterisk', 'recursive' => true],
            ['path' => '/var/lib/mysql', 'user' => 'mysql', 'group' => 'mysql', 'recursive' => true],
            ['path' => '/var/log/mysql', 'user' => 'mysql', 'group' => 'mysql', 'recursive' => true],
            ['path' => '/run/mysqld', 'user' => 'mysql', 'group' => 'mysql', 'recursive' => false],
            ['path' => '/var/lib/redis', 'user' => 'redis', 'group' => 'redis', 'recursive' => true],
            ['path' => '/var/log/redis', 'user' => 'redis', 'group' => 'redis', 'recursive' => true],
            ['path' => '/run/redis', 'user' => 'redis', 'group' => 'redis', 'recursive' => false],
        ];
    }

    /**
     * Optional trees (dev host or env) that PHP/Captain also write.
     *
     * @return list<array{path: string, user: string, group: string, recursive: bool}>
     */
    public function optionalRules(): array
    {
        $rules = [];
        $modules = getenv('CAPTAIN_MODULES_DIR');
        if (!is_string($modules) || $modules === '') {
            $modules = '/usr/src/captainpbx-modules';
        }
        $modules = rtrim($modules, '/');
        if (is_dir($modules)) {
            $rules[] = ['path' => $modules, 'user' => 'captain', 'group' => 'captain', 'recursive' => true];
        }

        return $rules;
    }

    /**
     * Extra chmod after chown (secrets stay tight; nginx must read the SPA).
     *
     * @return list<array{path: string, mode: string}>
     */
    public function extraModes(): array
    {
        $app = $this->appRoot();
        $data = $this->dataRoot();

        return [
            ['path' => $app . '/bin', 'mode' => '0755'],
            ['path' => $app . '/frontend/dist', 'mode' => '0755'],
            ['path' => '/etc/captainpbx/login.hash', 'mode' => '0600'],
            ['path' => '/etc/captainpbx/ami.secret', 'mode' => '0640'],
            ['path' => '/etc/captainpbx/captain.env', 'mode' => '0640'],
            ['path' => $app . '/.ssh', 'mode' => '0700'],
            ['path' => $data . '/captainshield/secrets', 'mode' => '0700'],
            ['path' => '/var/lib/captainpbx/captainshield/secrets', 'mode' => '0700'],
            ['path' => '/run/captainpbx', 'mode' => '0750'],
        ];
    }

    public function dataRoot(): string
    {
        $env = getenv('CAPTAIN_DATADIR');
        if (is_string($env) && $env !== '') {
            return rtrim($env, '/');
        }

        return '/var/lib/captainpbx';
    }

    public function appRoot(): string
    {
        $env = getenv('CAPTAINCORE_ROOT');
        if (is_string($env) && $env !== '' && is_dir($env)) {
            return rtrim($env, '/');
        }
        if (is_dir('/opt/captainpbx')) {
            return '/opt/captainpbx';
        }

        return captain_repo_root();
    }

    public function isSafePath(string $path): bool
    {
        if ($path === '/' || $path === '') {
            return false;
        }
        if (!str_starts_with($path, '/')) {
            return false;
        }
        if (str_contains($path, '..')) {
            return false;
        }

        return true;
    }
}
