<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Http\Controllers\DashboardController;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

final class CheckDashboardAvailability extends Command
{
    protected $signature = 'dashboard:check-availability {--validate : Validate configuration before startup}';

    protected $description = 'Check that the configured dashboard URL serves this instance';

    public function handle(): int
    {
        $origin = config('dashboard.origin');

        if ($origin === null) {
            if ($this->option('validate')) {
                $url = rtrim((string) config('app.url'), '/').config('dashboard.path');
                $this->line("(.env) DASHBOARD_URL not set - using {$url} for dashboard deployment; slug /dashboard blocked for public page creation");
            }

            return self::SUCCESS;
        }

        if ($this->option('validate')) {
            return self::SUCCESS;
        }

        $this->line("(.env) DASHBOARD_URL set to {$origin}... checking availability...");
        $failure = 'The local FrankenPHP readiness check did not return HTTP 200 within 90 seconds.';

        if ($this->waitForLocalReadiness()) {
            for ($attempt = 1; $attempt <= 6; $attempt++) {
                $failure = $this->check($origin.'/login');
                if ($failure === null) {
                    $this->info("✅ Availability test for {$origin} successful");

                    return self::SUCCESS;
                }

                if ($attempt < 6) {
                    Sleep::for(10)->seconds();
                }
            }
        }

        $this->error("❌ Availability test for {$origin} failed");
        $this->error($failure);

        return self::FAILURE;
    }

    private function waitForLocalReadiness(): bool
    {
        $deadline = hrtime(true) + 90_000_000_000;

        while (($remainingMs = intdiv($deadline - hrtime(true), 1_000_000)) > 0) {
            $timeout = min(1000, $remainingMs) / 1000;
            try {
                if (Http::withoutRedirecting()->connectTimeout($timeout)->timeout($timeout)->get('http://127.0.0.1:8080/api/v1/health')->ok()) {
                    return true;
                }
            } catch (ConnectionException) {
                // FrankenPHP may still be starting.
            }

            $delay = min(250, (int) (($deadline - hrtime(true)) / 1_000_000));
            if ($delay > 0) {
                Sleep::for($delay)->milliseconds();
            }
        }

        return false;
    }

    private function check(string $url): ?string
    {
        try {
            $response = Http::withoutRedirecting()->connectTimeout(5)->timeout(5)->head($url);
        } catch (ConnectionException $exception) {
            $cause = $exception->getPrevious();
            $errno = $cause instanceof ConnectException || $cause instanceof RequestException
                ? ($cause->getHandlerContext()['errno'] ?? null)
                : null;

            return match ($errno) {
                5, 6 => 'DNS resolution failed.',
                7 => 'Could not connect to the dashboard host.',
                28 => 'Dashboard request timed out.',
                35, 51, 58, 59, 60, 77, 83, 90, 91 => 'TLS handshake or certificate verification failed.',
                default => 'Could not complete the dashboard request.',
            };
        }

        if (! $response->ok()) {
            $status = $response->status();

            return $response->redirect() ? "Unexpected redirect (HTTP {$status})." : "Unexpected HTTP status {$status}.";
        }

        $instance = config('dashboard.instance');

        return \is_string($instance) && $instance !== '' && $response->header(DashboardController::INSTANCE_HEADER) === $instance
            ? null
            : 'The dashboard response did not identify this instance.';
    }
}
