<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ApiHttpExceptionResponseTest extends TestCase
{
    #[DataProvider('httpErrors')]
    public function test_api_http_errors_use_the_envelope_without_an_accept_header(
        int $status,
        string $message,
        string $expectedMessage,
    ): void {
        Route::get('/api/test-http-error', function () use ($status, $message): void {
            abort($status, $message);
        });

        $this
            ->get('/api/test-http-error')
            ->assertStatus($status)
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson(['data' => null, 'message' => $expectedMessage, 'errors' => null]);
    }

    /** @return array<string, array{int, string, string}> */
    public static function httpErrors(): array
    {
        return [
            'unauthenticated fallback' => [401, '', 'Unauthenticated.'],
            'unauthenticated message' => [401, 'Authentication changed.', 'Authentication changed.'],
            'conflict fallback' => [409, '', 'Conflict.'],
            'conflict message' => [
                409,
                'Account membership changed. Reload before saving.',
                'Account membership changed. Reload before saving.',
            ],
        ];
    }
}
