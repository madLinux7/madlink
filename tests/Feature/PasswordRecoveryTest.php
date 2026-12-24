<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\PasswordRecoveryNotification;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Override;
use PragmaRX\Google2FA\Google2FA;
use SensitiveParameter;
use Tests\Concerns\EnablesMailFeatures;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class PasswordRecoveryTest extends TestCase
{
    use EnablesMailFeatures, RefreshDatabase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->enableMailFeatures();
        Notification::fake();
        $this
            ->withHeader('Origin', 'http://localhost:8080')
            ->withSession(['_token' => 'reset-test'])
            ->withHeader('X-CSRF-TOKEN', 'reset-test');
    }

    private function payload(User $user, #[SensitiveParameter] string $token): array
    {
        return [
            'email' => $user->email,
            'token' => $token,
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ];
    }

    public function test_request_is_uniform_and_never_changes_factors(): void
    {
        $user = User::factory()->create([
            'two_factor_secret' => Crypt::encryptString('secret'),
            'two_factor_confirmed_at' => now(),
        ]);
        $inactive = User::factory()->owner()->create(['is_active' => false]);
        $lockedOut = User::factory()->employee($inactive)->create();
        $known = $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk()->json();
        $this->assertSame(
            $known,
            $this->postJson('/api/v1/auth/forgot-password', ['email' => 'unknown@example.com'])->assertOk()->json(),
        );
        $this->assertSame(
            $known,
            $this->postJson('/api/v1/auth/forgot-password', ['email' => $inactive->email])->assertOk()->json(),
        );
        $this->assertSame(
            $known,
            $this->postJson('/api/v1/auth/forgot-password', ['email' => $lockedOut->email])->assertOk()->json(),
        );
        $this->assertSame(
            $known,
            $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk()->json(),
        );
        Notification::assertSentToTimes($user, PasswordRecoveryNotification::class, 1);
        Notification::assertNotSentTo($inactive, PasswordRecoveryNotification::class);
        Notification::assertNotSentTo($lockedOut, PasswordRecoveryNotification::class);
        $this->assertNotNull($user->fresh()?->two_factor_secret);
    }

    public function test_success_consumes_token_removes_factors_revokes_access_and_limits_context(): void
    {
        $user = User::factory()->create([
            'two_factor_secret' => Crypt::encryptString('secret'),
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => '[]',
            'two_factor_last_used_timestep' => 123,
        ]);
        $user->passkeys()->create(['name' => 'key', 'credential_id' => 'credential', 'credential' => '{}']);
        $user->createToken('old');
        DB::table('sessions')->insert([
            'id' => 'old-session',
            'user_id' => $user->id,
            'payload' => '',
            'last_activity' => time(),
        ]);
        $token = Password::createToken($user);
        $this
            ->postJson('/api/v1/auth/reset-password', $this->payload($user, $token))
            ->assertOk()
            ->assertJsonPath('data.enrollment_expires_in', 900);
        $fresh = $user->fresh();
        $this->assertTrue(Hash::check('new-password-123', $fresh?->password));
        $this->assertNotSame($user->remember_token, $fresh?->remember_token);
        foreach ([
            'two_factor_secret',
            'two_factor_recovery_codes',
            'two_factor_confirmed_at',
            'two_factor_last_used_timestep',
        ] as $field) {
            $this->assertNull($fresh?->$field);
        }
        $this->assertSame(0, $fresh->passkeys()->count());
        $this->assertSame(0, $fresh->tokens()->count());
        $this->assertDatabaseMissing('sessions', ['id' => 'old-session']);
        $this->assertFalse(Password::tokenExists($fresh, $token));
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $this->getJson('/api/v1/security')->assertUnauthorized();
        $this->getJson('/api/v1/auth/recovery/security')->assertOk();
        $this->withHeader('X-CSRF-TOKEN', session()->token());
        $secret = $this->postJson('/api/v1/auth/recovery/totp')->assertOk()->json('data.secret');
        $code = app(Google2FA::class)->getCurrentOtp($secret);
        $this->withHeader('X-CSRF-TOKEN', session()->token());
        $this
            ->postJson('/api/v1/auth/recovery/totp/confirm', ['code' => $code])
            ->assertOk()
            ->assertJsonCount(8, 'data.recovery_codes');
        $this->assertNotNull($user->fresh()?->two_factor_confirmed_at);
        $this->getJson('/api/v1/auth/recovery/passkeys/options')->assertOk();
        $this->withHeader('X-CSRF-TOKEN', session()->token());
        $this->postJson('/api/v1/auth/recovery/finish')->assertOk();
        $this->getJson('/api/v1/auth/recovery/security')->assertUnauthorized();
        $this->withHeader('X-CSRF-TOKEN', session()->token());
        $this->postJson('/api/v1/auth/reset-password', $this->payload($user, $token))->assertUnprocessable();
    }

    public function test_expired_replaced_inactive_and_disabled_tokens_cannot_reset(): void
    {
        $user = User::factory()->owner()->create();
        $old = Password::createToken($user);
        $new = Password::createToken($user);
        $this->postJson('/api/v1/auth/reset-password', $this->payload($user, $old))->assertUnprocessable();
        DB::table('password_reset_tokens')->update(['created_at' => now()->subMinutes(61)]);
        $this->postJson('/api/v1/auth/reset-password', $this->payload($user, $new))->assertUnprocessable();
        $token = Password::createToken($user);
        DB::table('global_settings')->update(['value' => 'false']);
        $this->postJson('/api/v1/auth/reset-password', $this->payload($user, $token))->assertConflict();
        DB::table('global_settings')->update(['value' => 'true']);
        $user->update(['is_active' => false]);
        $this->withHeader('X-CSRF-TOKEN', session()->token());
        $this->postJson('/api/v1/auth/reset-password', $this->payload($user, $token))->assertUnprocessable();
        $this->assertTrue(Hash::check('password', $user->fresh()?->password));
        $employee = User::factory()->employee($user)->create();
        $token = Password::createToken($employee);
        $this->postJson('/api/v1/auth/reset-password', $this->payload($employee, $token))->assertUnprocessable();
    }

    public function test_enrollment_expiry_and_old_version_rejected(): void
    {
        $user = User::factory()->create();
        $this->postJson('/api/v1/auth/reset-password', $this->payload($user, Password::createToken($user)))->assertOk();
        $this->withHeader('X-CSRF-TOKEN', session()->token());
        $this->travel(16)->minutes();
        $this->postJson('/api/v1/auth/recovery/totp')->assertUnauthorized();
        $this->travelBack();
        $user->fresh()->increment('authentication_version');
        $this->getJson('/api/v1/auth/recovery/security')->assertUnauthorized();
    }

    public function test_csrf_is_required_for_both_password_recovery_posts(): void
    {
        $this->enforceCsrfProtection();

        $user = User::factory()->create();
        $token = Password::createToken($user);
        $this->withHeader('X-CSRF-TOKEN', 'invalid');
        $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertStatus(419);
        $this->postJson('/api/v1/auth/reset-password', $this->payload($user, $token))->assertStatus(419);
        $this->assertTrue(Password::tokenExists($user, $token));
        Notification::assertNothingSent();
    }

    public function test_reset_invalidates_an_old_login_challenge(): void
    {
        $user = User::factory()->create();
        $version = $user->authentication_version;
        $this->postJson('/api/v1/auth/reset-password', $this->payload($user, Password::createToken($user)))->assertOk();
        $this->withSession(['login.id' => $user->id, 'login.version' => $version]);
        $this->withHeader('X-CSRF-TOKEN', session()->token());
        $this->postJson('/api/v1/auth/two-factor-challenge', ['code' => '123456'])->assertUnprocessable();
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_request_limits_and_stateful_requirement(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/forgot-password', ['email' => 'unknown@example.com'])->assertOk();
        }
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'unknown@example.com'])->assertTooManyRequests();
    }
}
