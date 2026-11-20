<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Config;

interface ConfigProvider
{
    /**
     * @return list<ConfigFragment>
     */
    public function fragments(): array;
}
