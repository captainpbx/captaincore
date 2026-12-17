<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\FeatureCode;

use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;
use CaptainPbx\CaptainCore\Database\Validation\ValidationException;
use CaptainPbx\CaptainCore\FeatureCode\FeatureCodeDecl;
use CaptainPbx\CaptainCore\FeatureCode\FeatureCodeOverrideStore;
use CaptainPbx\CaptainCore\FeatureCode\FeatureCodeProvider;
use CaptainPbx\CaptainCore\FeatureCode\FeatureCodeRegistry;
use CaptainPbx\CaptainCore\FeatureCode\NullFeatureCodeOverrideStore;
use PHPUnit\Framework\TestCase;

final class FeatureCodeRegistryTest extends TestCase
{
    private const TENANT = '01ARZ3NDEKTSV4RRFFQ69G5FAV';

    public function testResolvesDefaultsAndCompilesSingleWriterBody(): void
    {
        $vm = $this->provider('voicemail.check', 'voicemail', 'Check voicemail', '*97', ['NoOp(vm)', 'Hangup()']);
        $registry = new FeatureCodeRegistry([$vm], new NullFeatureCodeOverrideStore());
        $ctx = TenantContext::forTenant(self::TENANT);
        $codes = $registry->resolve($ctx);
        self::assertCount(1, $codes);
        self::assertSame('*97', $codes[0]->pattern);
        self::assertTrue($codes[0]->enabled);

        $body = $registry->compileFeaturesContext($ctx, 'tenant-demo-features');
        self::assertStringContainsString('[tenant-demo-features]', $body);
        self::assertSame(1, substr_count($body, '[tenant-demo-features]'));
        self::assertStringContainsString('exten => *97,1,NoOp(vm)', $body);
        self::assertStringContainsString('same => n,Hangup()', $body);
    }

    public function testPrefixCodeCompilesPatternExtension(): void
    {
        $ic = new class implements FeatureCodeProvider {
            public function declarations(): array
            {
                return [new FeatureCodeDecl('paging.intercom', 'paging', 'Intercom', '*80', true, true)];
            }

            public function compile(TenantContext $context, string $featureId, string $effectivePattern): array
            {
                return ['Goto(tenant-demo-page,${EXTEN},1)'];
            }
        };
        $registry = new FeatureCodeRegistry([$ic], new NullFeatureCodeOverrideStore());
        $body = $registry->compileFeaturesContext(TenantContext::forTenant(self::TENANT), 'tenant-demo-features');
        self::assertStringContainsString('exten => _*80.,1,Goto(tenant-demo-page,${EXTEN},1)', $body);
        self::assertStringNotContainsString('exten => *80,1,', $body);
    }

    public function testBarePrefixAlsoCompilesExactPattern(): void
    {
        $cfa = new class implements FeatureCodeProvider {
            public function declarations(): array
            {
                return [new FeatureCodeDecl('ext.cfa_set', 'extensions', 'Call forward always (toggle)', '*72', true, true, '', true)];
            }

            public function compile(TenantContext $context, string $featureId, string $effectivePattern): array
            {
                return ['NoOp(cfa)', 'Hangup()'];
            }
        };
        $registry = new FeatureCodeRegistry([$cfa], new NullFeatureCodeOverrideStore());
        $body = $registry->compileFeaturesContext(TenantContext::forTenant(self::TENANT), 'tenant-demo-features');
        self::assertStringContainsString('exten => _*72.,1,NoOp(cfa)', $body);
        self::assertStringContainsString('exten => *72,1,NoOp(cfa)', $body);
    }

    public function testPerTenantOverridesDoNotLeak(): void
    {
        $store = new class implements FeatureCodeOverrideStore {
            public function forTenant(TenantContext $context): array
            {
                if ($context->tenantId() === '01ARZ3NDEKTSV4RRFFQ69G5FAV') {
                    return ['voicemail.check' => ['pattern' => '*98', 'enabled' => true]];
                }

                return [];
            }
        };
        $vm = $this->provider('voicemail.check', 'voicemail', 'Check voicemail', '*97', ['NoOp(a)', 'Hangup()']);
        $registry = new FeatureCodeRegistry([$vm], $store);
        $a = $registry->resolve(TenantContext::forTenant('01ARZ3NDEKTSV4RRFFQ69G5FAV'));
        $b = $registry->resolve(TenantContext::forTenant('01BX5ZZKBKACTAV9WEVGEMMVRZ'));
        self::assertSame('*98', $a[0]->pattern);
        self::assertSame('*97', $b[0]->pattern);
    }

    public function testCollisionFailsClosed(): void
    {
        $a = $this->provider('alpha.code', 'alpha', 'Alpha', '*97', ['NoOp(a)', 'Hangup()']);
        $b = $this->provider('beta.code', 'beta', 'Beta', '*97', ['NoOp(b)', 'Hangup()']);
        $registry = new FeatureCodeRegistry([$a, $b], new NullFeatureCodeOverrideStore());
        $this->expectException(ValidationException::class);
        $registry->compileFeaturesContext(TenantContext::forTenant(self::TENANT), 'tenant-demo-features');
    }

    public function testANewDefaultCodeStepsAsideForATenantsOwnChoice(): void
    {
        $store = new class implements FeatureCodeOverrideStore {
            public function forTenant(TenantContext $context): array
            {
                return ['alpha.code' => ['pattern' => '*43', 'enabled' => null]];
            }
        };
        $a = $this->provider('alpha.code', 'alpha', 'Alpha', '*97', ['NoOp(a)', 'Hangup()']);
        $b = $this->provider('beta.code', 'beta', 'Beta', '*43', ['NoOp(b)', 'Hangup()']);
        $body = (new FeatureCodeRegistry([$a, $b], $store))->compileFeaturesContext(TenantContext::forTenant(self::TENANT), 'tenant-demo-features');
        self::assertStringContainsString('exten => *43,1,NoOp(a)', $body);
        self::assertStringNotContainsString('NoOp(b)', $body);
    }

    public function testDisabledCodeSkipsCollision(): void
    {
        $store = new class implements FeatureCodeOverrideStore {
            public function forTenant(TenantContext $context): array
            {
                return ['beta.code' => ['pattern' => null, 'enabled' => false]];
            }
        };
        $a = $this->provider('alpha.code', 'alpha', 'Alpha', '*97', ['NoOp(a)', 'Hangup()']);
        $b = $this->provider('beta.code', 'beta', 'Beta', '*97', ['NoOp(b)', 'Hangup()']);
        $registry = new FeatureCodeRegistry([$a, $b], $store);
        $body = $registry->compileFeaturesContext(TenantContext::forTenant(self::TENANT), 'tenant-demo-features');
        self::assertStringContainsString('exten => *97,1,NoOp(a)', $body);
        self::assertStringNotContainsString('NoOp(b)', $body);
    }

    /**
     * @param list<string> $lines
     */
    private function provider(string $id, string $module, string $label, string $pattern, array $lines): FeatureCodeProvider
    {
        return new class ($id, $module, $label, $pattern, $lines) implements FeatureCodeProvider {
            /** @param list<string> $lines */
            public function __construct(
                private readonly string $id,
                private readonly string $module,
                private readonly string $label,
                private readonly string $pattern,
                private readonly array $lines,
            ) {
            }

            public function declarations(): array
            {
                return [new FeatureCodeDecl($this->id, $this->module, $this->label, $this->pattern, true)];
            }

            public function compile(TenantContext $context, string $featureId, string $effectivePattern): array
            {
                return $this->lines;
            }
        };
    }
}
