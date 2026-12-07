<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Importing;

final readonly class ImportOutcome
{
    public const CREATED = 'created';
    public const UPDATED = 'updated';
    public const SKIPPED = 'skipped';
    public const UNCHANGED = 'unchanged';

    /**
     * @param list<ImportIssue> $issues
     */
    public function __construct(
        public string $action,
        public string $id,
        public array $issues = [],
    ) {
    }
}
