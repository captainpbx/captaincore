<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Jobs\Handler;

use CaptainPbx\CaptainCore\Geoip\GeoIpLookup;
use CaptainPbx\CaptainCore\Jobs\JobHandler;
use CaptainPbx\CaptainCore\Ops\SystemAgent;

/** Install DB-IP Lite MMDBs when missing so EndpointWatch location works on new appliances. */
final class GeoipEnsureJobHandler implements JobHandler
{
    public function __construct(
        private readonly GeoIpLookup $geoip,
        private readonly SystemAgent $agent,
    ) {
    }

    public function jobTypeId(): string
    {
        return 'geoip-ensure';
    }

    public function handle(string $runId, string $scopeKey): string
    {
        if ($this->geoip->ready()) {
            return 'geoip ready';
        }
        $result = $this->agent->call('geoip.install');
        if (!$result->ok) {
            return 'geoip.install: ' . ($result->error ?? 'failed');
        }

        return $result->message !== '' ? $result->message : 'geoip installed';
    }
}
