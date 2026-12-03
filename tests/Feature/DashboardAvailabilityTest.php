<?php

declare(strict_types=1);

namespace Tests\Feature;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class DashboardAvailabilityTest extends TestCase
{
    private const string ORIGIN = 'https://dashboard.madl.ink';

    #[DataProvider('invalidUrls')]
    public function test_invalid_configuration_explains_the_invalid_component(string $url, string $reason): void
    {
        config(['app.env' => 'production', 'app.url' => 'https://madl.ink']);
        $previous = $_SERVER['DASHBOARD_URL'] ?? null;
        $_SERVER['DASHBOARD_URL'] = $url;

        try {
            $dashboard = require config_path('dashboard.php');
            $this->assertStringContainsString($reason, $dashboard['error']);
            $this->assertStringNotContainsString('fixture-password', $dashboard['error']);
            $this->assertNull($dashboard['origin']);
        } finally {
            if ($previous === null) {
                unset($_SERVER['DASHBOARD_URL']);
            } else {
                $_SERVER['DASHBOARD_URL'] = $previous;
            }
        }
    }

    public static function invalidUrls(): array
    {
        return [
            ['http://dashboard.madl.ink', 'HTTPS is required'],
            ['https://MADL.INK:8443/', 'host must differ'],
            ['https://dashboard.madl.ink/editor', 'path must be empty or /'],
            ['https://dashboard.madl.ink/?mode=1', 'query string'],
            ['https://dashboard.madl.ink/#login', 'fragment'],
            ['https://user:fixture-password@dashboard.madl.ink', 'credentials'],
            ['https://dashboard.madl.ink:0', 'port'],
            ['false', 'path must be empty or /'],
        ];
    }

    public function test_default_mode_reports_the_shared_url_without_network_requests(): void
    {
        config(['app.url' => 'https://madl.ink', 'dashboard.origin' => null]);
        Http::fake([]);

        $this->artisan('dashboard:check-availability', ['--validate' => true])
            ->expectsOutput('(.env) DASHBOARD_URL not set - using https://madl.ink/dashboard for dashboard deployment; slug /dashboard blocked for public page creation')
            ->assertSuccessful();

        Http::assertNothingSent();
    }

    public function test_probe_succeeds_after_readiness_and_a_transient_proxy_failure(): void
    {
        config(['dashboard.origin' => self::ORIGIN, 'dashboard.instance' => 'this-instance']);
        Sleep::fake();
        Http::fake([
            'http://127.0.0.1:8080/api/v1/health' => Http::sequence()->pushStatus(503)->pushStatus(200),
            self::ORIGIN.'/login' => Http::sequence()->pushStatus(503)
                ->push('', 200, ['X-Madlink-Dashboard-Instance' => 'this-instance']),
        ]);

        $this->artisan('dashboard:check-availability')
            ->expectsOutput('✅ Availability test for '.self::ORIGIN.' successful')
            ->assertSuccessful();

        Http::assertSentCount(4);
        Http::assertSent(fn ($request): bool => $request->method() === 'HEAD' && $request->url() === self::ORIGIN.'/login');
    }

    #[DataProvider('failedResponses')]
    public function test_probe_reports_failure_after_six_attempts(int $status, ?int $errno, string $reason): void
    {
        config(['dashboard.origin' => self::ORIGIN, 'dashboard.instance' => 'this-instance']);
        Sleep::fake();
        $attempts = 0;
        Http::fake([
            'http://127.0.0.1:8080/api/v1/health' => Http::response(),
            self::ORIGIN.'/login' => function () use ($status, $errno, &$attempts) {
                $attempts++;
                if ($errno !== null) {
                    $request = new Request('HEAD', self::ORIGIN.'/login');
                    if ($errno === 60) {
                        throw new RequestException('Certificate verification failed', $request, null, null, ['errno' => $errno]);
                    }

                    throw new ConnectException('Network error', $request, null, ['errno' => $errno]);
                }

                return Http::response('', $status, ['X-Madlink-Dashboard-Instance' => 'other-instance']);
            },
        ]);

        $this->artisan('dashboard:check-availability')
            ->expectsOutput('❌ Availability test for '.self::ORIGIN.' failed')
            ->expectsOutput($reason)
            ->assertFailed();

        $this->assertSame(6, $attempts);
    }

    public static function failedResponses(): array
    {
        return [
            'wrong instance' => [200, null, 'The dashboard response did not identify this instance.'],
            'redirect' => [302, null, 'Unexpected redirect (HTTP 302).'],
            'HTTP error' => [502, null, 'Unexpected HTTP status 502.'],
            'DNS failure' => [0, 6, 'DNS resolution failed.'],
            'TLS failure' => [0, 60, 'TLS handshake or certificate verification failed.'],
            'timeout' => [0, 28, 'Dashboard request timed out.'],
        ];
    }
}
