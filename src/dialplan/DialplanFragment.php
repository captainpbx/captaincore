<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Dialplan;

final readonly class DialplanFragment
{
    public function __construct(
        public string $context,
        public string $contents,
        public string $module,
    ) {
        if (!preg_match('/^[a-z][a-z0-9-]*$/', $context)) {
            throw new \InvalidArgumentException('Invalid dialplan context');
        }
    }
}
