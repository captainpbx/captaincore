<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Config;

final readonly class ConfigFragment
{
    public function __construct(
        public string $filename,
        public string $contents,
        public string $module,
    ) {
        if (!preg_match('~^(?:[a-z0-9-]+/)?[a-z0-9._-]+\.(?:conf|json)$~', $filename)) {
            throw new \InvalidArgumentException('Invalid generated filename');
        }
        if (str_contains($contents, "\0")) {
            throw new \InvalidArgumentException('Config fragment must not contain NUL');
        }
    }
}
