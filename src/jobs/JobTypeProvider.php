<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Jobs;

interface JobTypeProvider
{
    /** @return list<JobType> */
    public function jobTypes(): array;
}
