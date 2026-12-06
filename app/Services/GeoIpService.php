<?php

declare(strict_types=1);

namespace App\Services;

use Exception;
use GeoIp2\Database\Reader;
use GeoIp2\Exception\AddressNotFoundException;
use Illuminate\Support\Facades\Log;
use MaxMind\Db\Reader\InvalidDatabaseException;

class GeoIpService
{
    private ?Reader $reader = null;

    private bool $initialized = false;

    /**
     * Resolve an IP address to an ISO 3166-1 alpha-2 country code.
     * Returns null if the database is missing, the IP is private/reserved, or lookup fails.
     * The IP address is never stored — used only for this lookup and then discarded.
     */
    public function resolveCountry(string $ip): ?string
    {
        $reader = $this->getReader();

        if ($reader === null) {
            return null;
        }

        try {
            $record = $reader->country($ip);

            return $record->country->isoCode;
        } catch (AddressNotFoundException) {
            // Private/reserved IP or not in database — expected for local dev
            return null;
        } catch (Exception $e) {
            // Reader messages embed the looked-up address; log only the type.
            Log::warning('GeoIP lookup failed', ['error' => $e::class]);

            return null;
        }
    }

    /**
     * Check whether the GeoLite2 database file is available.
     */
    public function isDatabaseAvailable(): bool
    {
        return file_exists($this->getDatabasePath());
    }

    /**
     * Get the path where the GeoIP country database should be stored.
     * The download command installs to this path, so the container volume wins even before the first download.
     */
    public function getDatabasePath(): string
    {
        if (is_dir('/data/geoip')) {
            return '/data/geoip/country.mmdb';
        }

        return storage_path('app/geoip/country.mmdb');
    }

    private function getReader(): ?Reader
    {
        if ($this->initialized) {
            return $this->reader;
        }

        $this->initialized = true;
        $path = $this->getDatabasePath();

        if (! file_exists($path)) {
            Log::info(
                'GeoIP database not found — country lookups disabled. Run "php artisan app:download-geoip" to enable.',
            );

            return null;
        }

        try {
            $this->reader = new Reader($path);
        } catch (InvalidDatabaseException $e) {
            Log::error('GeoLite2 database is invalid', ['error' => $e->getMessage()]);
            $this->reader = null;
        }

        return $this->reader;
    }
}
