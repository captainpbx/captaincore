<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Geoip;

use CaptainPbx\CaptainCore\Net\IpHost;
use MaxMind\Db\Reader;
use MaxMind\Db\Reader\InvalidDatabaseException;

/**
 * Reads DB-IP Lite City / ASN / Country MMDB files from disk.
 *
 * Directory comes from DI (`CAPTAIN_GEOIP_DIR`, else `{CAPTAIN_DATADIR}/geoip`).
 * Never bake host-specific data-dir names into this class.
 */
final class FilesystemMmdbGeoIpLookup implements GeoIpLookup
{
    private const CITY = 'dbip-city-lite.mmdb';
    private const ASN = 'dbip-asn-lite.mmdb';
    private const COUNTRY = 'dbip-country-lite.mmdb';

    private ?Reader $cityReader = null;
    private ?Reader $asnReader = null;
    private ?Reader $countryReader = null;
    private bool $readersLoaded = false;

    public function __construct(
        private readonly string $databaseDir = '/var/lib/captainpbx/geoip',
    ) {
    }

    public function ready(): bool
    {
        $dir = rtrim($this->databaseDir, '/');
        $city = $dir . '/' . self::CITY;
        $asn = $dir . '/' . self::ASN;
        try {
            // @ - missing dir or open_basedir must not become ErrorException under APP_DEBUG.
            return @is_readable($city) && @is_readable($asn)
                && (int) (@filesize($city) ?: 0) > 0
                && (int) (@filesize($asn) ?: 0) > 0;
        } catch (\Throwable) {
            return false;
        }
    }

    public function lookup(string $ip): ?array
    {
        $ip = IpHost::normalize($ip);
        if ($ip === null || !IpHost::isPublic($ip)) {
            return null;
        }

        $this->ensureReaders();
        $countryCode = null;
        $countryName = null;
        $city = null;
        $asn = null;
        $org = null;

        if ($this->cityReader !== null) {
            try {
                $rec = $this->cityReader->get($ip);
                if (is_array($rec)) {
                    $countryCode = $this->pickCountryCode($rec);
                    $countryName = $this->pickCountryName($rec, $countryCode);
                    $city = $this->pickCityName($rec);
                }
            } catch (InvalidDatabaseException | \InvalidArgumentException) {
                // ignore bad record
            }
        }

        if ($countryCode === null && $this->countryReader !== null) {
            try {
                $rec = $this->countryReader->get($ip);
                if (is_array($rec)) {
                    $countryCode = $this->pickCountryCode($rec);
                    $countryName = $this->pickCountryName($rec, $countryCode);
                }
            } catch (InvalidDatabaseException | \InvalidArgumentException) {
                // ignore
            }
        }

        if ($this->asnReader !== null) {
            try {
                $rec = $this->asnReader->get($ip);
                if (is_array($rec)) {
                    if (isset($rec['autonomous_system_number']) && is_numeric($rec['autonomous_system_number'])) {
                        $n = (int) $rec['autonomous_system_number'];
                        $asn = $n > 0 ? $n : null;
                    }
                    $orgName = $rec['autonomous_system_organization'] ?? null;
                    if (is_string($orgName) && trim($orgName) !== '') {
                        $org = trim($orgName);
                    }
                }
            } catch (InvalidDatabaseException | \InvalidArgumentException) {
                // ignore
            }
        }

        if ($countryCode === null && $city === null && $asn === null && $org === null) {
            return null;
        }

        return [
            'country' => $countryName ?? $countryCode,
            'country_code' => $countryCode,
            'city' => $city,
            'asn' => $asn,
            'org' => $org,
        ];
    }

    private function ensureReaders(): void
    {
        if ($this->readersLoaded) {
            return;
        }
        $this->readersLoaded = true;
        $dir = rtrim($this->databaseDir, '/');
        $this->cityReader = $this->openReader($dir . '/' . self::CITY);
        $this->asnReader = $this->openReader($dir . '/' . self::ASN);
        $this->countryReader = $this->openReader($dir . '/' . self::COUNTRY);
    }

    private function openReader(string $path): ?Reader
    {
        try {
            if (!@is_readable($path) || (int) (@filesize($path) ?: 0) < 1024) {
                return null;
            }

            return new Reader($path);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param array<string, mixed> $rec
     */
    private function pickCountryCode(array $rec): ?string
    {
        $code = $rec['country']['iso_code']
            ?? $rec['registered_country']['iso_code']
            ?? null;
        if (!is_string($code) || $code === '') {
            return null;
        }

        return strtoupper($code);
    }

    /**
     * @param array<string, mixed> $rec
     */
    private function pickCountryName(array $rec, ?string $fallbackCode): ?string
    {
        $name = $rec['country']['names']['en']
            ?? $rec['registered_country']['names']['en']
            ?? null;
        if (is_string($name) && $name !== '') {
            return $name;
        }

        return $fallbackCode;
    }

    /**
     * @param array<string, mixed> $rec
     */
    private function pickCityName(array $rec): ?string
    {
        $names = $rec['city']['names'] ?? null;
        if (!is_array($names)) {
            return null;
        }
        $name = $names['en'] ?? (is_array($names) ? reset($names) : null);
        if (!is_string($name) || $name === '') {
            return null;
        }

        return $name;
    }
}
