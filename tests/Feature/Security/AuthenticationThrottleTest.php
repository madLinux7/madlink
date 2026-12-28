<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Sleep;
use Laravel\Sanctum\Sanctum;
use Override;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class AuthenticationThrottleTest extends TestCase
{
    use RefreshDatabase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ValidateCsrfToken::class);
        Sleep::fake();
    }

    public function test_unknown_and_known_addresses_receive_identical_failed_login_responses(): void
    {
        User::factory()->create(['email' => 'known@example.com', 'password' => 'correct-password']);

        $unknown = $this
            ->fromClient('198.51.100.70')
            ->dashboard()
            ->postJson('/api/v1/auth/login', [
                'email' => 'unknown@example.com',
                'password' => 'invalid-password',
            ]);
        $known = $this
            ->fromClient('198.51.100.71')
            ->dashboard()
            ->postJson('/api/v1/auth/login', [
                'email' => 'known@example.com',
                'password' => 'invalid-password',
            ]);

        $this->assertSame($known->getStatusCode(), $unknown->getStatusCode());
        $this->assertSame($known->json(), $unknown->json());
        $this->assertSame('5', $unknown->headers->get('X-RateLimit-Limit'));
        $this->assertSame($known->headers->get('X-RateLimit-Limit'), $unknown->headers->get('X-RateLimit-Limit'));
        $this->assertSame(
            $known->headers->get('X-RateLimit-Remaining'),
            $unknown->headers->get('X-RateLimit-Remaining'),
        );
    }

    public function test_password_address_budget_applies_to_unknown_addresses(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this
                ->dashboard()
                ->postJson('/api/v1/auth/login', [
                    'email' => 'unknown@example.com',
                    'password' => 'invalid-password',
                ])
                ->assertUnprocessable();
        }

        $this
            ->dashboard()
            ->postJson('/api/v1/auth/login', [
                'email' => 'unknown@example.com',
                'password' => 'invalid-password',
            ])
            ->assertTooManyRequests();
    }

    public function test_password_address_budget_is_shared_by_spellings_of_the_same_address(): void
    {
        $spellings = ['USER@Example.com ', 'user@example.com'];

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this
                ->dashboard()
                ->postJson('/api/v1/auth/login', [
                    'email' => $spellings[$attempt % 2],
                    'password' => 'invalid-password',
                ])
                ->assertUnprocessable();
        }

        $this
            ->dashboard()
            ->postJson('/api/v1/auth/login', [
                'email' => $spellings[1],
                'password' => 'invalid-password',
            ])
            ->assertTooManyRequests();
    }

    public function test_password_login_rejects_a_non_string_address_through_input_validation(): void
    {
        $this
            ->dashboard()
            ->postJson('/api/v1/auth/login', [
                'email' => ['user@example.com'],
                'password' => 'invalid-password',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    public function test_sessionless_authentication_floods_do_not_consume_stateful_rate_budgets(): void
    {
        $sessionlessRequests = [
            [31, fn () => $this->postJson('/api/v1/auth/login', [])],
            [31, fn () => $this->postJson('/api/v1/auth/two-factor-challenge', [])],
            [30, fn () => $this->getJson('/api/v1/auth/passkeys/options')],
            [31, fn () => $this->postJson('/api/v1/auth/passkeys', [])],
        ];

        foreach ($sessionlessRequests as [$attempts, $request]) {
            for ($attempt = 0; $attempt < $attempts; $attempt++) {
                $request()->assertStatus(419);
            }
        }

        $this
            ->dashboard()
            ->postJson('/api/v1/auth/login', [
                'email' => 'missing@example.com',
                'password' => 'invalid-password',
            ])
            ->assertUnprocessable();

        $this
            ->dashboard()
            ->withSession(['login.id' => 'missing-user'])
            ->postJson('/api/v1/auth/two-factor-challenge', ['code' => '000000'])
            ->assertUnprocessable();

        $this->dashboard()->getJson('/api/v1/auth/passkeys/options')->assertOk();
        $this->dashboard()->postJson('/api/v1/auth/passkeys', [])->assertUnprocessable();
    }

    public function test_sessionless_authenticated_passkey_registration_requests_do_not_consume_the_session_budget(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('security-test')->plainTextToken;
        $sessionlessRegistrationRequests = [
            [30, fn () => $this->withToken($token)->getJson('/api/v1/security/passkeys/options')],
            [31, fn () => $this->withToken($token)->postJson('/api/v1/security/passkeys', [])],
        ];

        foreach ($sessionlessRegistrationRequests as [$attempts, $request]) {
            for ($attempt = 0; $attempt < $attempts; $attempt++) {
                $request()->assertForbidden();
            }
        }

        Sanctum::actingAs($user);
        $this->withoutToken()->dashboard()->getJson('/api/v1/security/passkeys/options')->assertOk();
    }

    public function test_protected_passkey_registration_rejects_unauthenticated_requests_before_throttling(): void
    {
        $unauthenticatedRegistrationRequests = [
            [30, fn () => $this->getJson('/api/v1/security/passkeys/options')],
            [31, fn () => $this->postJson('/api/v1/security/passkeys', [])],
        ];

        foreach ($unauthenticatedRegistrationRequests as [$attempts, $request]) {
            for ($attempt = 0; $attempt < $attempts; $attempt++) {
                $request()->assertUnauthorized();
            }
        }
    }

    public function test_password_client_ceiling_is_isolated_per_client(): void
    {
        for ($attempt = 0; $attempt < 30; $attempt++) {
            $this
                ->fromClient('198.51.100.10')
                ->dashboard()
                ->postJson('/api/v1/auth/login', [
                    'email' => "missing{$attempt}@example.com",
                    'password' => 'invalid-password',
                ])
                ->assertUnprocessable();
        }

        $this
            ->fromClient('198.51.100.10')
            ->dashboard()
            ->postJson('/api/v1/auth/login', [
                'email' => 'another-missing@example.com',
                'password' => 'invalid-password',
            ])
            ->assertTooManyRequests();

        $this
            ->fromClient('203.0.113.20')
            ->dashboard()
            ->postJson('/api/v1/auth/login', [
                'email' => 'another-missing@example.com',
                'password' => 'invalid-password',
            ])
            ->assertUnprocessable();
    }

    public function test_password_address_budget_does_not_block_a_different_address(): void
    {
        $firstUser = User::factory()->create(['email' => 'first@example.com']);
        $secondUser = User::factory()->create(['email' => 'second@example.com']);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this
                ->dashboard()
                ->postJson('/api/v1/auth/login', [
                    'email' => $firstUser->email,
                    'password' => 'invalid-password',
                ])
                ->assertUnprocessable();
        }

        $this
            ->dashboard()
            ->postJson('/api/v1/auth/login', [
                'email' => $firstUser->email,
                'password' => 'invalid-password',
            ])
            ->assertTooManyRequests();

        $this
            ->dashboard()
            ->postJson('/api/v1/auth/login', [
                'email' => $secondUser->email,
                'password' => 'invalid-password',
            ])
            ->assertUnprocessable();
    }

    public function test_two_factor_client_ceiling_is_isolated_per_client(): void
    {
        for ($attempt = 0; $attempt < 30; $attempt++) {
            $this
                ->fromClient('198.51.100.30')
                ->dashboard()
                ->postJson('/api/v1/auth/two-factor-challenge', ['code' => '000000'])
                ->assertUnprocessable();
        }

        $this
            ->fromClient('198.51.100.30')
            ->dashboard()
            ->postJson('/api/v1/auth/two-factor-challenge', ['code' => '000000'])
            ->assertTooManyRequests();

        $this
            ->fromClient('203.0.113.40')
            ->dashboard()
            ->postJson('/api/v1/auth/two-factor-challenge', ['code' => '000000'])
            ->assertUnprocessable();
    }

    public function test_passkey_client_ceiling_is_isolated_per_client(): void
    {
        for ($attempt = 0; $attempt < 60; $attempt++) {
            $this
                ->fromClient('198.51.100.50')
                ->withSessionCookie(str_pad((string) $attempt, 40, 'c'))
                ->dashboard()
                ->getJson('/api/v1/auth/passkeys/options')
                ->assertOk();
        }

        $this
            ->fromClient('198.51.100.50')
            ->withSessionCookie(str_repeat('d', 40))
            ->dashboard()
            ->getJson('/api/v1/auth/passkeys/options')
            ->assertTooManyRequests();

        $this
            ->fromClient('203.0.113.60')
            ->withSessionCookie(str_repeat('e', 40))
            ->dashboard()
            ->getJson('/api/v1/auth/passkeys/options')
            ->assertOk();
    }

    public function test_two_factor_challenge_budget_does_not_block_a_different_challenge(): void
    {
        $firstUser = $this->userWithTwoFactorAuthentication();
        $secondUser = $this->userWithTwoFactorAuthentication();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this
                ->dashboard()
                ->withSession(['login.id' => $firstUser->id, 'login.version' => $firstUser->authentication_version])
                ->postJson('/api/v1/auth/two-factor-challenge', ['code' => '000000'])
                ->assertUnprocessable();
        }

        $this
            ->dashboard()
            ->withSession(['login.id' => $firstUser->id, 'login.version' => $firstUser->authentication_version])
            ->postJson('/api/v1/auth/two-factor-challenge', ['code' => '000000'])
            ->assertTooManyRequests();

        $this
            ->dashboard()
            ->withSession(['login.id' => $secondUser->id, 'login.version' => $secondUser->authentication_version])
            ->postJson('/api/v1/auth/two-factor-challenge', ['code' => '000000'])
            ->assertUnprocessable();
    }

    public function test_two_factor_requests_without_a_login_challenge_have_no_shared_fallback_budget(): void
    {
        for ($attempt = 0; $attempt < 6; $attempt++) {
            $this
                ->dashboard()
                ->postJson('/api/v1/auth/two-factor-challenge', ['code' => '000000'])
                ->assertUnprocessable();
        }
    }

    public function test_passkey_session_budget_does_not_block_a_different_session(): void
    {
        $firstSessionId = str_repeat('a', 40);
        $secondSessionId = str_repeat('b', 40);

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this
                ->withSessionCookie($firstSessionId)
                ->dashboard()
                ->getJson('/api/v1/auth/passkeys/options')
                ->assertOk();
        }

        $this
            ->withSessionCookie($firstSessionId)
            ->dashboard()
            ->getJson('/api/v1/auth/passkeys/options')
            ->assertTooManyRequests();

        $this
            ->withSessionCookie($secondSessionId)
            ->dashboard()
            ->getJson('/api/v1/auth/passkeys/options')
            ->assertOk();
    }

    private function dashboard(): static
    {
        return $this->withCredentials()
            ->withHeader('Origin', 'http://localhost:8080');
    }

    private function fromClient(string $ipAddress): static
    {
        return $this->withServerVariables([
            'REMOTE_ADDR' => '172.18.0.2',
            'HTTP_X_FORWARDED_FOR' => $ipAddress,
        ]);
    }

    private function withSessionCookie(string $sessionId): static
    {
        return $this->withCookie((string) config('session.cookie'), $sessionId);
    }

    private function userWithTwoFactorAuthentication(): User
    {
        $user = User::factory()->create();
        app(TwoFactorService::class)->beginEnrollment($user);
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        return $user;
    }
}
