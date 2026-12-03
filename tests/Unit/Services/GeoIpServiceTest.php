<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\GeoIpService;
use Tests\TestCase;

class GeoIpServiceTest extends TestCase
{
    private GeoIpService $service;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new GeoIpService;
    }

    public function test_returns_null_when_database_is_missing(): void
    {
        $service = $this->createServiceWithFakePath();
        $result = $service->resolveCountry('8.8.8.8');

        $this->assertNull($result);
    }

    public function test_returns_null_for_localhost(): void
    {
        $service = $this->createServiceWithFakePath();
        $result = $service->resolveCountry('127.0.0.1');

        $this->assertNull($result);
    }

    public function test_returns_null_for_private_ip(): void
    {
        $service = $this->createServiceWithFakePath();
        $result = $service->resolveCountry('192.168.1.1');

        $this->assertNull($result);
    }

    public function test_is_database_available_returns_false_when_missing(): void
    {
        $service = $this->createServiceWithFakePath();
        $this->assertFalse($service->isDatabaseAvailable());
    }

    private function createServiceWithFakePath(): GeoIpService
    {
        return new class extends GeoIpService {
            #[\Override]
            public function getDatabasePath(): string
            {
                return '/tmp/nonexistent-geoip-db.mmdb';
            }
        };
    }

    public function test_get_database_path_returns_storage_path(): void
    {
        $path = $this->service->getDatabasePath();

        $this->assertStringContainsString('geoip/country.mmdb', $path);
    }

    public function test_repeated_calls_are_consistent(): void
    {
        $service = $this->createServiceWithFakePath();
        // Verify lazy initialization doesn't cause inconsistent results
        $result1 = $service->resolveCountry('8.8.8.8');
        $result2 = $service->resolveCountry('1.1.1.1');

        $this->assertNull($result1);
        $this->assertNull($result2);
    }
}
