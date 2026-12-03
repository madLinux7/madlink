<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class CookieCsrfTest extends TestCase
{
    use RefreshDatabase;

    public function test_stateful_login_requires_csrf_and_authenticates_with_the_sanctum_cookie_handshake(): void
    {
        $this->enforceCsrfProtection();

        User::factory()->create([
            'email' => 'csrf@example.com',
            'password' => 'secret123',
        ]);

        $this
            ->dashboard()
            ->postJson('/api/v1/auth/login', [
                'email' => 'csrf@example.com',
                'password' => 'secret123',
            ])
            ->assertStatus(419);

        $csrf = $this->dashboard()->get('/sanctum/csrf-cookie');
        $csrf->assertNoContent();

        $sessionCookieName = (string) config('session.cookie');
        $xsrfCookie = $csrf->getCookie('XSRF-TOKEN');
        $rawXsrfCookie = $csrf->getCookie('XSRF-TOKEN', false);
        $sessionCookie = $csrf->getCookie($sessionCookieName);

        $this->assertNotNull($xsrfCookie);
        $this->assertNotNull($rawXsrfCookie);
        $this->assertNotNull($sessionCookie);

        $this
            ->dashboard()
            ->withCookies([
                'XSRF-TOKEN' => $xsrfCookie->getValue(),
                $sessionCookieName => $sessionCookie->getValue(),
            ])
            ->withHeader('X-XSRF-TOKEN', $rawXsrfCookie->getValue())
            ->postJson('/api/v1/auth/login', [
                'email' => 'csrf@example.com',
                'password' => 'secret123',
            ])
            ->assertOk()
            ->assertJsonMissingPath('data.token');

        $this->assertAuthenticated();
    }

    private function dashboard(): static
    {
        return $this->withHeader('Origin', 'http://localhost:8080');
    }
}
