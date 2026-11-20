<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Dialplan;

interface DialplanProvider
{
    /**
     * @return list<DialplanFragment>
     */
    public function fragments(): array;
}
