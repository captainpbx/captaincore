<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Console;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * CaptainPBX CLI on Symfony Console.
 *
 * Canonical names: captain:<group>:<action> (framework) or captain:<module>:<action> (modules).
 * Friendly forms accepted by bin/captain:
 *   captain modules list
 *   captain shield status
 *   captain:captainshield:status
 *   captain shield:status
 */
final class CaptainCliApplication extends Application
{
    /** Symfony built-ins - never rewrite to captain:… */
    private const BUILTINS = [
        'list', 'help', 'about', 'completion', 'dump-completion',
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
CaptainPBX CLI (Symfony Console) — run as user captain; do not run PHP as root.

Friendly forms (recommended):
  captain modules list|install|upgrade|uninstall|enable|disable …
  captain db migrate|purge
  captain auth create-platform-admin --username=… --password=…
  captain events ingest
  captain services
  captain services start|stop|restart [--all|SERVICE]
  captain services logs SERVICE [--follow]
  captain logs
  captain logs list|show|follow [--source=web|auth|jobs|events|db|voice|redis]
  captain perms check|fix
  captain chown                 # same as perms fix
  captain chown check
  captain shield status|blocked|ban|unban|trust|untrust|lookup|panic-open

Canonical Symfony names:
  captain:<group|module>:<action>
  e.g. captain:modules:list   captain:captainshield:status

Modules register commands under modules/{id}/backend/console/ with
  #[AsCommand(name: 'captain:{module}:{action}', …)]
They are auto-discovered; no shell wrapper per module.

List all CaptainPBX commands:  captain list captain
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

        // Symfony built-ins (list, help, about, …)
        if (in_array($first, self::BUILTINS, true)) {
            return array_merge([$script], $args);
        }

        // captain logs → live tail (also captain logs --source=web)
        if ($first === 'logs' && (!isset($args[1]) || str_starts_with((string) $args[1], '-'))) {
            return array_merge([$script, 'captain:logs:follow'], array_slice($args, 1));
        }

        // captain perms → dry-run ownership check
        if ($first === 'perms' && (!isset($args[1]) || str_starts_with((string) $args[1], '-'))) {
            return array_merge([$script, 'captain:perms:check'], array_slice($args, 1));
        }

        // captain chown → fix owners (alias for perms fix)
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

        // Already canonical or a short colon form (captainshield:status → captain:captainshield:status).
        if (str_starts_with($first, 'captain:') || str_contains($first, ':')) {
            if (!str_starts_with($first, 'captain:') && $this->looksLikeCaptainGroup($first)) {
                $args[0] = 'captain:' . $first;
            }

            return array_merge([$script], $args);
        }

        // Friendly: captain <group> <action> […]
        if (isset($args[1]) && $this->isActionToken($args[1])) {
            $command = 'captain:' . $first . ':' . $args[1];

            return array_merge([$script, $command], array_slice($args, 2));
        }

        // Friendly default: captain modules → captain:modules:list
        if ($this->isGroupToken($first)) {
            return array_merge([$script, 'captain:' . $first . ':list'], array_slice($args, 1));
        }

        return array_merge([$script], $args);
    }

    private function looksLikeCaptainGroup(string $name): bool
    {
        $group = explode(':', $name, 2)[0];

        return $this->isGroupToken($group);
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
