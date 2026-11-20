<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\FeatureCode;

/** Resolved feature code for one tenant (defaults + optional override). */
final readonly class EffectiveFeatureCode
{
    public function __construct(
        public string $id,
        public string $moduleId,
        public string $label,
        public string $defaultPattern,
        public string $pattern,
        public bool $enabled,
        public bool $enabledByDefault,
        public bool $patternOverridden,
        public bool $enabledOverridden,
        public bool $prefix = false,
        public string $help = '',
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'module' => $this->moduleId,
            'label' => $this->label,
            'default_pattern' => $this->defaultPattern,
            'pattern' => $this->pattern,
            'enabled' => $this->enabled,
            'enabled_by_default' => $this->enabledByDefault,
            'pattern_overridden' => $this->patternOverridden,
            'enabled_overridden' => $this->enabledOverridden,
            'is_default' => !$this->patternOverridden && !$this->enabledOverridden,
            'prefix' => $this->prefix,
            'help' => $this->help,
        ];
    }
}
