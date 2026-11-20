<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Console;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Captain - Captain Core control CLI (who controls the systems).
 *
 * Canonical: captain:<group|module>:<action>
 * Friendly:
 *   captain list modules
 *   captain install <module>
 *   captain modules list
 *   captain shield status
 */
final class CaptainApplication extends Application
{
    private const BUILTINS = [
        'list', 'help', 'about', 'completion', 'dump-completion',
    ];

    /** Verbs that map to captain:modules:<verb> when used as captain <verb> <module> */
    private const MODULE_VERBS = [
        'install', 'upgrade', 'uninstall', 'enable', 'disable',
    ];

    public function run(?InputInterface $input = null, ?OutputInterface $output = null): int
    {
        if ($input === null) {
            /** @var list<string> $argv */
            $argv = $_SERVER['argv'] ?? ['captain'];
            $input = new ArgvInput($this->normalizeArgv($argv));
        }

        return parent::run($input, $output);
    }

    public function getHelp(): string
    {
        return <<<'EOF'
Captain — Captain Core control CLI for CaptainPBX (run as user captain; never as root).

Modules
  captain list modules
  captain install|upgrade|uninstall|enable|disable <module>
  captain modules list|install|release|…

Jobs
  captain jobs list|status|scan
  captain jobs:exec <run-id>   # worker callback; do not run by hand

Platform
  captain db migrate|purge
  captain events ingest
  captain services              # status table of stack units
  captain services status|list
  captain services start|stop|restart [--all|SERVICE]
  captain services logs SERVICE [--follow] [--lines=N]
  captain logs                 # follow the whole stack (Ctrl-C to stop)
  captain logs list|show|follow [--source=…] [--service=asterisk|jobs|…]
  captain perms check          # dry-run owners
  captain perms fix            # captain / asterisk / www-data / mysql / redis
  captain chown                # same as perms fix (after accidental root edits)
  captain chown check          # same as perms check
  captain geoip status         # DB-IP Lite MMDB presence under {CAPTAIN_DATADIR}/geoip
  captain geoip update [--force]  # download/refresh via system-agent
  captain auth create-platform-admin --username=… --password=…
  captain factory-reset --yes   # root only; first-login seed captain again
  captain asterisk seed-ami
  captain notify publish
  captain mail test
  captain:systemwatch:collect  # pull SystemWatch host/telephony samples
  captain:endpointwatch:collect  # EndpointWatch snapshots + alerts per tenant

Module commands
  captain shield status|blocked|ban|unban|trust|untrust|lookup|panic-open
  captain <module> <action>
  Canonical: captain:<module>:<action>

List all Captain commands:  captain list captain
EOF;
    }

    /**
     * @param list<string> $argv
     * @return list<string>
     */
    public function normalizeArgv(array $argv): array
    {
        if ($argv === []) {
            return ['captain'];
        }

        $script = $argv[0];
        $args = array_values(array_slice($argv, 1));
        if ($args === []) {
            return [$script, 'list', 'captain'];
        }

        $first = $args[0];
        if (!in_array($first, self::BUILTINS, true) && $first !== 'console' && $first !== '-h' && $first !== '--help') {
            $args[0] = CaptainArgvAliases::token($first);
            $first = $args[0];
        }

        if (in_array($first, ['-h', '--help'], true)) {
            return [$script, 'list', 'captain'];
        }

        if ($first === 'console') {
            return array_merge([$script], array_slice($args, 1));
        }

        // captain list modules → captain:modules:list
        if ($first === 'list' && isset($args[1]) && $args[1] === 'modules') {
            return array_merge([$script, 'captain:modules:list'], array_slice($args, 2));
        }

        // captain list captain|captain|… - Symfony list namespace
        if (in_array($first, self::BUILTINS, true)) {
            return array_merge([$script], $args);
        }

        // captain install|upgrade|… <module>
        if (in_array($first, self::MODULE_VERBS, true) && isset($args[1]) && $this->isGroupToken($args[1])) {
            return array_merge(
                [$script, 'captain:modules:' . $first, $args[1]],
                array_slice($args, 2),
            );
        }

        // captain logs → live tail (also captain logs --source=web)
        if ($first === 'logs' && (!isset($args[1]) || str_starts_with((string) $args[1], '-'))) {
            return array_merge([$script, 'captain:logs:follow'], array_slice($args, 1));
        }

        // captain perms → dry-run ownership check
        if ($first === 'perms' && (!isset($args[1]) || str_starts_with((string) $args[1], '-'))) {
            return array_merge([$script, 'captain:perms:check'], array_slice($args, 1));
        }

        // captain chown → fix owners (alias for perms fix); captain chown check → dry-run
        if ($first === 'chown') {
            $second = $args[1] ?? null;
            if ($second === null || str_starts_with((string) $second, '-')) {
                return array_merge([$script, 'captain:perms:fix'], array_slice($args, 1));
            }
            if ($second === 'check' || $second === 'dry-run' || $second === 'plan') {
                return array_merge([$script, 'captain:perms:check'], array_slice($args, 2));
            }
            if ($second === 'fix') {
                return array_merge([$script, 'captain:perms:fix'], array_slice($args, 2));
            }
        }

        // Already canonical
        if (str_starts_with($first, 'captain:') || str_starts_with($first, 'captain:')) {
            if (str_starts_with($first, 'captain:')) {
                $args[0] = 'captain:' . substr($first, strlen('captain:'));
            }

            return array_merge([$script], $args);
        }

        if (str_contains($first, ':')) {
            if (!str_starts_with($first, 'captain:') && $this->looksLikeGroup($first)) {
                $args[0] = 'captain:' . $first;
            }

            return array_merge([$script], $args);
        }

        // captain <group> <action> […]
        if (isset($args[1]) && $this->isActionToken($args[1])) {
            return array_merge(
                [$script, 'captain:' . $first . ':' . $args[1]],
                array_slice($args, 2),
            );
        }

        // captain modules → captain:modules:list
        if ($this->isGroupToken($first)) {
            return array_merge([$script, 'captain:' . $first . ':list'], array_slice($args, 1));
        }

        return array_merge([$script], $args);
    }

    private function looksLikeGroup(string $name): bool
    {
        return $this->isGroupToken(explode(':', $name, 2)[0]);
    }

    private function isGroupToken(string $token): bool
    {
        return (bool) preg_match('/^[a-z][a-z0-9_-]*$/i', $token);
    }

    private function isActionToken(string $token): bool
    {
        if (str_starts_with($token, '-')) {
            return false;
        }

        return (bool) preg_match('/^[a-z][a-z0-9_-]*$/i', $token);
    }
}
