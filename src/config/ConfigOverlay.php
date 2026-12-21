<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Config;

/**
 * Adds fragments that depend on what every ConfigProvider produced.
 * An overlay may read the generated fragments but never changes them.
 */
interface ConfigOverlay
{
    /**
     * @param list<ConfigFragment> $generated
     * @return list<ConfigFragment> fragments to write next to the generated ones
     */
    public function overlay(array $generated): array;
}
