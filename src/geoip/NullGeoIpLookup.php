<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Geoip;

/** No-op GeoIP for tests and environments without MMDB files. */
final class NullGeoIpLookup implements GeoIpLookup
{
    public function ready(): bool
    {
        return false;
    }

    public function lookup(string $ip): ?array
    {
        return null;
    }
}
