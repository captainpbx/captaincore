<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Importing;

use CaptainPbx\CaptainCore\Importing\ImportTarget;

final class InMemoryImportTargetContractTest extends ImportTargetContractTestCase
{
    private InMemoryImportTarget $target;

    protected function setUp(): void
    {
        parent::setUp();
        $this->target = new InMemoryImportTarget('team');
    }

    protected function target(): ImportTarget
    {
        return $this->target;
    }

    protected function sampleRecord(): array
    {
        return ['name' => 'Sales'];
    }

    protected function otherTenantRecord(): array
    {
        return ['name' => 'Support'];
    }
}
