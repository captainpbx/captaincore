<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\FeatureCode;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;
use CaptainPbx\CaptainCore\Database\Validation\ValidationException;

final class FeatureCodeRegistry
{
    /** @var array<string, FeatureCodeDecl> */
    private array $decls = [];

    /** @var array<string, FeatureCodeProvider> */
    private array $providersByFeature = [];

    /** @param iterable<FeatureCodeProvider> $providers */
    public function __construct(
        iterable $providers,
        private readonly FeatureCodeOverrideStore $overrides,
    ) {
        foreach ($providers as $provider) {
            foreach ($provider->declarations() as $decl) {
                if (isset($this->decls[$decl->id])) {
                    throw new \LogicException('Duplicate feature code id: ' . $decl->id);
                }
                $this->decls[$decl->id] = $decl;
                $this->providersByFeature[$decl->id] = $provider;
            }
        }
    }

    /** @return list<FeatureCodeDecl> */
    public function declarations(): array
    {
        return array_values($this->decls);
    }

    /**
     * @return list<EffectiveFeatureCode>
     */
    public function resolve(TenantContext $context): array
    {
        $overrides = $this->overrides->forTenant($context);
        $out = [];
        foreach ($this->decls as $decl) {
            $ov = $overrides[$decl->id] ?? null;
            $pattern = $decl->defaultPattern;
            $patternOverridden = false;
            if (is_array($ov) && array_key_exists('pattern', $ov) && $ov['pattern'] !== null && $ov['pattern'] !== '') {
                $pattern = (string) $ov['pattern'];
                $patternOverridden = $pattern !== $decl->defaultPattern;
            }
            $enabled = $decl->enabledByDefault;
            $enabledOverridden = false;
            if (is_array($ov) && array_key_exists('enabled', $ov) && $ov['enabled'] !== null) {
                $enabled = (bool) $ov['enabled'];
                $enabledOverridden = $enabled !== $decl->enabledByDefault;
            }
            FeatureCodePattern::assertValid($pattern);
            $out[] = new EffectiveFeatureCode(
                $decl->id,
                $decl->moduleId,
                $decl->label,
                $decl->defaultPattern,
                $pattern,
                $enabled,
                $decl->enabledByDefault,
                $patternOverridden,
                $enabledOverridden,
                $decl->prefix,
                $decl->help,
            );
        }
        $out = $this->yieldToTenantChoices($out);
        usort($out, static fn (EffectiveFeatureCode $a, EffectiveFeatureCode $b): int => [$a->moduleId, $a->label, $a->id] <=> [$b->moduleId, $b->label, $b->id]);

        return $out;
    }

    /**
     * A code this tenant never touched steps aside when the tenant already gave its digits to another code.
     * Without this, an update that brings a new default code could stop Apply for everyone.
     *
     * @param list<EffectiveFeatureCode> $codes
     * @return list<EffectiveFeatureCode>
     */
    private function yieldToTenantChoices(array $codes): array
    {
        $chosen = array_filter($codes, static fn (EffectiveFeatureCode $c): bool => $c->enabled && $c->patternOverridden);

        return array_map(function (EffectiveFeatureCode $c) use ($chosen): EffectiveFeatureCode {
            if (!$c->enabled || $c->patternOverridden || $c->enabledOverridden) {
                return $c;
            }
            foreach ($chosen as $other) {
                if ($this->patternsOverlap($c, $other)) {
                    return new EffectiveFeatureCode($c->id, $c->moduleId, $c->label, $c->defaultPattern, $c->pattern, false, $c->enabledByDefault, false, false, $c->prefix, $c->help);
                }
            }

            return $c;
        }, $codes);
    }

    /**
     * Fail closed when two enabled codes share a pattern for this tenant.
     *
     * @param list<EffectiveFeatureCode> $codes
     */
    public function assertNoCollisions(array $codes): void
    {
        $enabled = [];
        foreach ($codes as $code) {
            if ($code->enabled) {
                $enabled[] = $code;
            }
        }
        $n = count($enabled);
        for ($i = 0; $i < $n; ++$i) {
            for ($j = $i + 1; $j < $n; ++$j) {
                if ($this->patternsOverlap($enabled[$i], $enabled[$j])) {
                    throw new ValidationException([
                        'pattern' => ['collision:' . $enabled[$i]->id . '+' . $enabled[$j]->id],
                    ]);
                }
            }
        }
    }

    private function patternsOverlap(EffectiveFeatureCode $a, EffectiveFeatureCode $b): bool
    {
        if ($a->pattern === $b->pattern) {
            return true;
        }
        if ($a->prefix && str_starts_with($b->pattern, $a->pattern)) {
            return true;
        }
        if ($b->prefix && str_starts_with($a->pattern, $b->pattern)) {
            return true;
        }

        return false;
    }

    /**
     * Body of [tenant-{slug}-features] including the context header.
     */
    public function compileFeaturesContext(TenantContext $context, string $contextName): string
    {
        $codes = $this->resolve($context);
        $this->assertNoCollisions($codes);
        $out = '[' . $contextName . "]\n";
        $any = false;
        foreach ($codes as $code) {
            if (!$code->enabled) {
                continue;
            }
            $any = true;
            $lines = $this->providersByFeature[$code->id]->compile($context, $code->id, $code->pattern);
            if ($lines === []) {
                throw new \LogicException('Feature code compile returned empty: ' . $code->id);
            }
            $decl = $this->decls[$code->id];
            $extens = $decl->prefix ? ['_' . $code->pattern . '.'] : [$code->pattern];
            if ($decl->prefix && $decl->barePrefix) {
                $extens[] = $code->pattern;
            }
            foreach ($extens as $exten) {
                $out .= 'exten => ' . $exten . ',1,' . $lines[0] . "\n";
                for ($i = 1, $n = count($lines); $i < $n; ++$i) {
                    $line = $lines[$i];
                    // Allow n(label),App so GotoIf(?label) works inside feature bodies.
                    if (preg_match('/^n(\(|,)/', $line) === 1) {
                        $out .= ' same => ' . $line . "\n";
                    } else {
                        $out .= ' same => n,' . $line . "\n";
                    }
                }
                $out .= "\n";
            }
        }
        if (!$any) {
            $out .= "; no enabled feature codes\n";
        }

        return $out;
    }
}
