<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Geoip;

/**
 * Local IP geolocation (DB-IP Lite MMDB). No remote lookup APIs.
 *
 * @phpstan-type GeoIpResult array{
 *   country: ?string,
 *   country_code: ?string,
 *   city: ?string,
 *   asn: ?int,
 *   org: ?string
 * }
 */
interface GeoIpLookup
{
    /**
     * True when city + ASN MMDB files are present and readable.
     */
    public function ready(): bool;

    /**
     * @return GeoIpResult|null null when IP is invalid/private or databases are missing
     */
    public function lookup(string $ip): ?array;
}
