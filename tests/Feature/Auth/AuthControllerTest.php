<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\Scraper\HeadlessFetcher;
use App\Services\TwoFactorService;
use Carbon\CarbonInterval;
use Closure;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use Mockery;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PragmaRX\Google2FA\Google2FA;
use SensitiveParameter;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class AuthControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ValidateCsrfToken::class);
        Sleep::fake();
    }

    public function test_login_uses_a_thirty_day_inactivity_session_and_never_issues_a_remember_cookie(): void
    {
        User::factory()->create([
            'email' => 'test@example.com',
            'password' => 'secret123',
        ]);

        $response = $this->dashboard()
            ->postJson('/api/v1/auth/login', [
                'email' => ' TEST@example.com ',
                'password' => 'secret123',
            ]);

        $response
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['requires_two_factor', 'user' => ['id', 'name', 'email', 'role']],
                'message',
                'errors',
            ])
            ->assertJsonMissingPath('data.token')
            ->assertJsonPath('data.user.email', 'test@example.com');

        $this->assertAuthenticated();
        $this->assertSame(60 * 24 * 30, config('session.lifetime'));
        $this->assertNull($response->getCookie(Auth::guard('web')->getRecallerName()));
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseHas('security_audits', ['event' => 'login.succeeded']);
    }

    public function test_login_rejects_inactive_accounts_like_a_wrong_password(): void
    {
        User::factory()
            ->disabled()
            ->create([
                'email' => 'test@example.com',
                'password' => 'correct-password',
            ]);

        $this->assertFailedLoginResponse($this->attemptLogin('test@example.com', 'correct-password'));

        $this->assertDatabaseHas('security_audits', [
            'event' => 'login.failed',
            'metadata' => json_encode(['reason' => 'inactive']),
        ]);
    }

    public function test_a_disabled_owner_locks_out_employees_until_the_owner_is_enabled_again(): void
    {
        $owner = User::factory()->owner()->create();
        $employee = User::factory()->employee($owner)->create([
            'email' => 'test@example.com',
            'password' => 'correct-password',
        ]);
        $token = $employee->createToken('test')->plainTextToken;

        $this->attemptLogin('test@example.com', 'correct-password')->assertOk();
        $this->dashboard()->getJson('/api/v1/me')->assertOk();

        $owner->update(['is_active' => false]);

        $this->dashboard()->getJson('/api/v1/me')->assertUnauthorized();
        $this->assertGuest('web');
        Sleep::fake();
        $this->assertFailedLoginResponse($this->attemptLogin('test@example.com', 'correct-password'));
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
        $this->withoutToken();
        $this->assertTrue($employee->fresh()?->is_active);

        $owner->update(['is_active' => true]);
        Auth::forgetGuards();

        $this->attemptLogin('test@example.com', 'correct-password')->assertOk();
    }

    public function test_login_rejects_a_wrong_password_with_the_shared_failure_response(): void
    {
        User::factory()->create(['email' => 'test@example.com', 'password' => 'correct-password']);

        $this->assertFailedLoginResponse($this->attemptLogin('test@example.com', 'wrong-password'));
    }

    public function test_login_rejects_accounts_without_a_password_like_a_wrong_password(): void
    {
        User::factory()->create(['email' => 'test@example.com', 'password' => null]);

        $this->assertFailedLoginResponse($this->attemptLogin('test@example.com', 'any-password'));
    }

    public function test_login_for_an_unknown_address_runs_a_password_hash_comparison(): void
    {
        $hasher = Mockery::mock(Hash::getFacadeRoot());
        Hash::swap($hasher);
        $hasher
            ->shouldReceive('check')
            ->once()
            ->with('wrong-password', Mockery::type('string'))
            ->passthru();

        $this->assertFailedLoginResponse($this->attemptLogin('unknown@example.com', 'wrong-password'));
    }

    /** @return array<string, array{Closure(): array<string, mixed>}> */
    public static function accountChangesDuringLogin(): array
    {
        return [
            'session version rotated' => [fn (): array => ['authentication_version' => DB::raw('authentication_version + 1')]],
            'account deactivated' => [fn (): array => ['is_active' => false]],
            'password replaced' => [fn (): array => ['password' => Hash::make('replacement-password')]],
        ];
    }

    /** @param Closure(): array<string, mixed> $changes */
    #[DataProvider('accountChangesDuringLogin')]
    public function test_login_rejects_accounts_that_change_during_the_attempt_like_a_wrong_password(Closure $changes): void
    {
        $user = User::factory()->create(['email' => 'test@example.com', 'password' => 'correct-password']);
        $changed = false;
        User::retrieved(function (User $retrieved) use ($user, $changes, &$changed): void {
            if (! $changed && $retrieved->is($user)) {
                $changed = true;
                DB::table('users')->where('id', $user->id)->update($changes());
            }
        });

        $this->assertFailedLoginResponse($this->attemptLogin('test@example.com', 'correct-password'));
        $this->assertGuest();
    }

    public function test_unknown_user_failure_is_not_audited(): void
    {
        $this->assertFailedLoginResponse($this->attemptLogin('unknown@example.com', 'wrong-password'));

        $this->assertDatabaseCount('security_audits', 0);
    }

    public function test_login_returns_422_on_missing_fields(): void
    {
        $this
            ->dashboard()
            ->postJson('/api/v1/auth/login', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_password_login_requires_totp_and_recovery_codes_are_single_use(): void
    {
        $user = User::factory()->create([
            'email' => 'mfa@example.com',
            'password' => 'secret123',
        ]);
        $twoFactor = app(TwoFactorService::class);
        $enrollment = $twoFactor->beginEnrollment($user);
        $code = app(Google2FA::class)->getCurrentOtp($enrollment['secret']);
        $recoveryCodes = $twoFactor->confirmEnrollment($user, $code);

        $this
            ->dashboard()
            ->postJson('/api/v1/auth/login', [
                'email' => 'mfa@example.com',
                'password' => 'secret123',
            ])
            ->assertOk()
            ->assertJsonPath('data.requires_two_factor', true)
            ->assertJsonMissingPath('data.user');

        $this
            ->dashboard()
            ->postJson('/api/v1/auth/two-factor-challenge', [
                'code' => $recoveryCodes[0],
            ])
            ->assertOk()
            ->assertJsonPath('data.user.email', 'mfa@example.com');

        $this->dashboard()->postJson('/api/v1/auth/logout')->assertOk();

        $this
            ->dashboard()
            ->postJson('/api/v1/auth/login', [
                'email' => 'mfa@example.com',
                'password' => 'secret123',
            ])
            ->assertOk();

        $this
            ->dashboard()
            ->postJson('/api/v1/auth/two-factor-challenge', [
                'code' => $recoveryCodes[0],
            ])
            ->assertUnprocessable();
    }

    public function test_logout_invalidates_the_current_session_without_deleting_token_infrastructure(): void
    {
        $user = User::factory()->create();
        $user->createToken('future-automation');

        $response = $this
            ->dashboard()
            ->actingAs($user)
            ->withSession(['authentication_version' => $user->authentication_version])
            ->postJson('/api/v1/auth/logout');

        $response->assertOk();
        $response->assertSessionMissing('authentication_version');
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_logout_requires_authentication(): void
    {
        $this
            ->dashboard()
            ->postJson('/api/v1/auth/logout')
            ->assertUnauthorized();
    }

    public function test_an_authenticated_session_expires_after_more_than_thirty_days_of_inactivity(): void
    {
        $user = User::factory()->create();

        $this
            ->dashboard()
            ->actingAs($user)
            ->withSession([
                'authentication_version' => $user->authentication_version,
                'authentication.last_activity_at' => now()->subDays(31)->getTimestamp(),
            ])
            ->getJson('/api/v1/me')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Session expired due to inactivity.');
    }

    public function test_an_authenticated_session_remains_active_at_thirty_days_of_inactivity(): void
    {
        $user = User::factory()->create();

        $this
            ->dashboard()
            ->actingAs($user)
            ->withSession([
                'authentication_version' => $user->authentication_version,
                'authentication.last_activity_at' => now()->subDays(30)->getTimestamp(),
            ])
            ->getJson('/api/v1/me')
            ->assertOk();

        $this->assertAuthenticatedAs($user);
    }

    public function test_me_reports_whether_link_import_is_available(): void
    {
        $user = User::factory()->create();

        foreach ([true, false] as $available) {
            $this->mock(HeadlessFetcher::class)->shouldReceive('isAvailable')->andReturn($available);

            $this->actingAs($user)
                ->getJson('/api/v1/me')
                ->assertOk()
                ->assertJsonPath('data.link_import_available', $available);
        }
    }

    private function dashboard(): static
    {
        return $this->withHeader('Origin', 'http://localhost:8080');
    }

    private function attemptLogin(string $email, #[SensitiveParameter] string $password): TestResponse
    {
        return $this->dashboard()->postJson('/api/v1/auth/login', ['email' => $email, 'password' => $password]);
    }

    private function assertFailedLoginResponse(TestResponse $response): void
    {
        $response->assertUnprocessable()->assertExactJson([
            'data' => null,
            'message' => 'Invalid credentials.',
            'errors' => ['email' => ['The provided credentials are incorrect.']],
        ]);
        // The failure is padded to the shared minimum duration, whatever the account state.
        Sleep::assertSlept(
            fn (CarbonInterval $remainder): bool => $remainder->totalMicroseconds > 0 && $remainder->totalMicroseconds <= 500_000,
        );
    }
}
