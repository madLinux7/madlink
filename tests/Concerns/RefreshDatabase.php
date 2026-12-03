<?php

declare(strict_types=1);

namespace Tests\Concerns;

use LogicException;

trait RefreshDatabase
{
    use \Illuminate\Foundation\Testing\RefreshDatabase;

    protected function migrateDatabases(): void
    {
        if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            throw new LogicException('Tests require an in-memory SQLite database.');
        }

        $this->artisan('migrate', ['--force' => true, '--no-interaction' => true]);
    }
}
