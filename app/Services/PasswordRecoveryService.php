<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\GlobalSetting;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;
use Throwable;

class PasswordRecoveryService
{
    public function __construct(
        private readonly GlobalSettingsService $settings,
        private readonly UserSecurityLock $lock,
        private readonly AuthenticationStateService $authentication,
    ) {}

    public function request(string $email): void
    {
        new Timebox()->call(
            function () use ($email): void {
                if (! $this->settings->enabled(GlobalSetting::ForgotPassword)) {
                    return;
                }
                try {
                    $user = User::query()->where('email', $email)->first();
                    if ($user?->hasActiveAccount()) {
                        $this->lock->run($user->id, fn () => Password::sendResetLink([
                            'email' => $email,
                            'is_active' => true,
                        ]));
                    }
                } catch (Throwable) {
                    // Keep recipient existence and delivery failures private.
                }
            },
            250_000,
        );
    }

    /** @param array<string, string> $credentials */
    public function reset(array $credentials, Request $request): void
    {
        $this->requireFeature();
        $user = User::query()->where('email', $credentials['email'])->first();
        if ($user === null || ! $user->hasActiveAccount()) {
            $this->invalid();
        }
        $id = (string) Str::ulid();
        $updated = $this->lock->run($user->id, function (User $locked) use ($credentials, $id): User {
            $this->requireFeature();
            $status = Password::reset([...$credentials, 'is_active' => true], function (
                User $user,
                #[SensitiveParameter]
                string $password,
            ): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                    'two_factor_secret' => null,
                    'two_factor_recovery_codes' => null,
                    'two_factor_confirmed_at' => null,
                    'two_factor_last_used_timestep' => null,
                ])->save();
                $user->passkeys()->delete();
                DB::table('recovery_enrollments')->where('user_id', $user->id)->delete();
                $this->authentication->rotate($user);
            });
            if ($status !== Password::PasswordReset) {
                $this->invalid();
            }
            $locked->refresh();
            DB::table('recovery_enrollments')->insert([
                'id' => $id,
                'user_id' => $locked->id,
                'authentication_version' => $locked->authentication_version,
                'expires_at' => now()->addMinutes(15),
            ]);
            DB::afterCommit(fn () => event(new PasswordReset($locked)));

            return $locked;
        });
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->put([
            'recovery_enrollment_id' => $id,
            'recovery_enrollment_version' => $updated->authentication_version,
        ]);
    }

    private function requireFeature(): void
    {
        abort_unless($this->settings->enabled(GlobalSetting::ForgotPassword), 409, 'Password recovery is unavailable.');
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['token' => ['This password reset link is unavailable.']]);
    }
}
