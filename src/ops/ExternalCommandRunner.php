<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Ops;

/**
 * Run a argv list as a child process. CLI-only (Captain), never from PHP-FPM.
 */
final class ExternalCommandRunner
{
    /**
     * @param list<string> $argv
     * @param-out list<string>|null $stdout
     */
    public function run(array $argv, bool $inheritStdio = true, ?array &$stdout = null): int
    {
        if ($argv === []) {
            return 1;
        }
        $line = implode(' ', array_map(static fn (string $part): string => escapeshellarg($part), $argv));
        if ($inheritStdio) {
            passthru($line, $code);

            return (int) $code;
        }
        $out = [];
        exec($line . ' 2>&1', $out, $code);
        $stdout = $out;

        return (int) $code;
    }
}
