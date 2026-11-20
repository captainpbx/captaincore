<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\FeatureCode;

/**
 * Module-declared feature code default (digits + label). Overrides live per tenant.
 */
final readonly class FeatureCodeDecl
{
    public function __construct(
        public string $id,
        public string $moduleId,
        public string $label,
        public string $defaultPattern,
        public bool $enabledByDefault = true,
        public bool $prefix = false,
        public string $help = '',
        /** When prefix, also compile the bare pattern so *72 (no extra digits) can toggle off. */
        public bool $barePrefix = false,
    ) {
        if ($id === '' || !preg_match('/^[a-z][a-z0-9_.-]*$/', $id)) {
            throw new \InvalidArgumentException('Invalid feature code id');
        }
        if ($moduleId === '' || !preg_match('/^[a-z][a-z0-9-]*$/', $moduleId)) {
            throw new \InvalidArgumentException('Invalid feature code module id');
        }
        if ($label === '') {
            throw new \InvalidArgumentException('Feature code label required');
        }
        FeatureCodePattern::assertValid($defaultPattern);
    }
}
