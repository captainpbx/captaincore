<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Destination;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;
use CaptainPbx\CaptainCore\Database\Validation\ValidationException;

final class DestinationRegistry
{
    /** @var array<string, DestinationCategoryProvider> */
    private array $providers = [];

    /** @param iterable<DestinationCategoryProvider> $providers */
    public function __construct(iterable $providers)
    {
        foreach ($providers as $provider) {
            $type = $provider->type();
            if (isset($this->providers[$type])) {
                throw new \LogicException('Duplicate destination category: ' . $type);
            }
            $this->providers[$type] = $provider;
        }
    }

    /** @return list<array<string, mixed>> */
    public function catalog(TenantContext $context): array
    {
        $out = [];
        foreach ($this->providers as $provider) {
            // One broken/unmigrated category must not blank inbound / IVR DestinationPicker.
            try {
                $targets = $provider->listTargets($context);
            } catch (\Throwable) {
                continue;
            }
            $out[] = [
                'type' => $provider->type(),
                'label' => $provider->label(),
                'order' => $provider->order(),
                'requires_target' => $provider->requiresTarget(),
                'targets' => $targets,
            ];
        }
        usort($out, static fn (array $a, array $b): int => [$a['order'], $a['label']] <=> [$b['order'], $b['label']]);

        return $out;
    }

    public function exists(TenantContext $context, DestinationRef $ref): bool
    {
        $provider = $this->providers[$ref->type] ?? null;
        return $provider !== null && (!$provider->requiresTarget() || $ref->id !== null)
            && $provider->exists($context, $ref->id, $ref->arg);
    }

    /** @return list<string> */
    public function compile(TenantContext $context, DestinationRef $ref): array
    {
        $provider = $this->requireProvider($ref->type);
        if (($provider->requiresTarget() && !$ref->id) || !$provider->exists($context, $ref->id, $ref->arg)) {
            throw new ValidationException(['destination' => ['missing']]);
        }

        return $provider->compile($context, $ref->id, $ref->arg);
    }

    /**
     * Dialplan compile must not abort Sync & Apply when one IVR/ringgroup target is stale.
     *
     * @return list<string>
     */
    public function compileOrHangup(TenantContext $context, DestinationRef $ref): array
    {
        try {
            return $this->compile($context, $ref);
        } catch (ValidationException) {
            return ['NoOp(CaptainPBX destination missing)', 'Hangup()'];
        }
    }

    public function labelFor(TenantContext $context, DestinationRef $ref): string
    {
        return $this->requireProvider($ref->type)->labelFor($context, $ref->id, $ref->arg);
    }

    private function requireProvider(string $type): DestinationCategoryProvider
    {
        return $this->providers[$type] ?? throw new ValidationException(['destination_type' => ['unknown']]);
    }
}
