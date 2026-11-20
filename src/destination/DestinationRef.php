<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Destination;

final readonly class DestinationRef
{
    public function __construct(
        public string $type,
        public ?string $id = null,
        public ?string $arg = null,
    ) {
        if (!preg_match('/^[a-z][a-z0-9_-]*$/', $type)) {
            throw new \InvalidArgumentException('Invalid destination type');
        }
    }
}
