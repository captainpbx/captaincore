<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Importing;

final readonly class ImportIssue
{
    public const BLOCKER = 'blocker';
    public const WARNING = 'warning';
    public const INFO = 'info';

    /**
     * @param array<string, mixed> $messageParams
     * @param array<string, mixed>|null $suggestion
     */
    public function __construct(
        public string $severity,
        public string $code,
        public ?string $field = null,
        public array $messageParams = [],
        public ?array $suggestion = null,
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'severity' => $this->severity,
            'code' => $this->code,
            'field' => $this->field,
            'message_params' => $this->messageParams,
            'suggestion' => $this->suggestion,
        ];
    }
}
