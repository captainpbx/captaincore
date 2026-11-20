<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Jobs\Handler;

use CaptainPbx\CaptainCore\Database\Retention\RetentionPurger;
use CaptainPbx\CaptainCore\Jobs\JobHandler;

final class DbPurgeJobHandler implements JobHandler
{
    public function __construct(
        private readonly RetentionPurger $purger,
    ) {
    }

    public function jobTypeId(): string
    {
        return 'db-purge';
    }

    public function handle(string $runId, string $scopeKey): string
    {
        if (!$this->purger->policy()->enabled) {
            return 'retention_enabled=0 (nothing deleted)';
        }
        $deleted = $this->purger->purgeAll();

        return sprintf(
            'purged events=%d records=%d daily=%d audit=%d logins=%d cel=%d',
            $deleted['cdr_events'],
            $deleted['cdr_records'],
            $deleted['cdr_report_daily'],
            $deleted['audit_events'],
            $deleted['auth_login_events'],
            $deleted['cel_source'],
        );
    }
}
