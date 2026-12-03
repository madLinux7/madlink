<?php

namespace Tests\Feature;

use Tests\TestCase;

class DebugEnvTest extends TestCase
{
    public function test_env()
    {
        echo 'APP_ENV: '.env('APP_ENV')."\n";
        echo "\nDB_CONNECTION: ".env('DB_CONNECTION')."\n";
        echo 'DB_DATABASE env: '.env('DB_DATABASE')."\n";
        echo 'DB_DATABASE config: '.config('database.connections.sqlite.database')."\n";
        $this->assertTrue(true);
    }
}
