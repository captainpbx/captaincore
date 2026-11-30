<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Ops;

/**
 * The appliance firewall as the setup wizard sees it. Implemented by Captain Shield.
 */
interface OperatorFirewall
{
    /**
     * @return array<string, mixed>
     */
    public function snapshot(): array;

    /**
     * Keep the operator's own address allowed so setup cannot lock them out.
     *
     * @return array<string, mixed>
     */
    public function ensureOperatorAccess(): array;

    /**
     * Browser IP plus private LAN /24 (never a public /24).
     *
     * @return list<string>
     */
    public function operatorAccessEntries(): array;

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function completeSetup(array $payload): array;
}
