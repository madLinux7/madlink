<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\ParallelTesting;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    #[\Override]
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        if (ParallelTesting::token() === false) {
            ParallelTesting::resolveTokenUsing(static fn (): string => (string) getmypid());
        }

        // Safety net: Always use an in-memory SQLite database for testing to prevent
        // wiping the real database when docker env vars or config caches leak into tests.
        if (config('database.default') === 'sqlite' && config('database.connections.sqlite.database') !== ':memory:') {
            config(['database.connections.sqlite.database' => ':memory:']);
            DB::purge('sqlite');
        }

        config(['theming.path' => base_path('tests/Fixtures/official-themes')]);
        Http::preventStrayRequests();

        return $app;
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');
    }

    /** Run the real CSRF checks only in tests that explicitly exercise them. */
    protected function enforceCsrfProtection(): void
    {
        $this->app->bind(ValidateCsrfToken::class, static function (Application $app): ValidateCsrfToken {
            return new class($app, $app->make(Encrypter::class)) extends ValidateCsrfToken
            {
                #[\Override]
                protected function runningUnitTests(): bool
                {
                    return false;
                }
            };
        });
    }
}
