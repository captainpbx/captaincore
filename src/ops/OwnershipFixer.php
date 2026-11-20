<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Ops;

use CaptainPbx\CaptainCore\Media\TenantMediaPaths;

/**
 * Build and run chown/chmod for the appliance tree.
 */
final class OwnershipFixer
{
    public function __construct(
        private readonly StackOwnershipCatalog $catalog,
        private readonly ExternalCommandRunner $runner,
        private readonly TenantMediaPaths $paths,
    ) {
    }

    /**
     * @return list<list<string>>
     */
    public function plan(): array
    {
        $jobs = [];
        $rules = array_merge($this->catalog->rules(), $this->catalog->optionalRules());
        foreach ($rules as $rule) {
            if (!$this->catalog->isSafePath($rule['path']) || !file_exists($rule['path'])) {
                continue;
            }
            $owner = $rule['user'] . ':' . $rule['group'];
            $jobs[] = $rule['recursive']
                ? ['chown', '-R', $owner, $rule['path']]
                : ['chown', $owner, $rule['path']];
            if ($rule['recursive'] && is_dir($rule['path'])) {
                $jobs[] = ['find', $rule['path'], '-type', 'd', '-exec', 'chmod', '0755', '{}', '+'];
                $jobs[] = ['find', $rule['path'], '-type', 'f', '-exec', 'chmod', '0644', '{}', '+'];
            }
        }
        foreach ($this->catalog->extraModes() as $extra) {
            if (!$this->catalog->isSafePath($extra['path']) || !file_exists($extra['path'])) {
                continue;
            }
            $jobs[] = ['chmod', $extra['mode'], $extra['path']];
        }
        $secrets = $this->paths->dataRoot() . '/captainshield/secrets';
        if (is_dir($secrets)) {
            $jobs[] = ['find', $secrets, '-type', 'd', '-exec', 'chmod', '0700', '{}', '+'];
            $jobs[] = ['find', $secrets, '-type', 'f', '-exec', 'chmod', '0600', '{}', '+'];
        }
        $desired = $this->paths->dataRoot() . '/captainshield/desired';
        if (is_dir($desired)) {
            // PHP (captain) must write desired; keep group-writable for pool + agent handoff.
            $jobs[] = ['find', $desired, '-type', 'd', '-exec', 'chmod', '2775', '{}', '+'];
            $jobs[] = ['find', $desired, '-type', 'f', '-exec', 'chmod', '0664', '{}', '+'];
        }
        $bin = $this->catalog->appRoot() . '/bin';
        if (is_dir($bin)) {
            $jobs[] = ['find', $bin, '-type', 'f', '-exec', 'chmod', '0755', '{}', '+'];
        }

        return $jobs;
    }

    /**
     * @return list<list<string>>
     */
    public function privilegedPlan(): array
    {
        $needSudo = !$this->isRoot();
        $out = [];
        foreach ($this->plan() as $argv) {
            $out[] = $needSudo ? array_merge(['sudo', '-n', '--'], $argv) : $argv;
        }

        return $out;
    }

    public function isRoot(): bool
    {
        return function_exists('posix_geteuid') && posix_geteuid() === 0;
    }
}
