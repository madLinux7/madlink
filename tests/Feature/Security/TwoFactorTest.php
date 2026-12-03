<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Models\User;
use App\Services\TwoFactorService;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    public function test_enrollment_encrypts_the_secret_hashes_recovery_codes_and_blocks_replay(): void
    {
        $user = User::factory()->create();
        $service = app(TwoFactorService::class);
        $enrollment = $service->beginEnrollment($user);
        $user->refresh();

        $this->assertNotSame($enrollment['secret'], $user->getRawOriginal('two_factor_secret'));
        $this->assertStringContainsString('otpauth://', $enrollment['provisioning_uri']);
        $this->assertStringContainsString('<svg', $enrollment['qr_svg']);
        $this->assertNull($user->two_factor_confirmed_at);

        $google2fa = app(Google2FA::class);
        $code = $google2fa->getCurrentOtp($enrollment['secret']);
        $this->assertTrue($google2fa->verifyKeyNewer($enrollment['secret'], $code, null));
        $recoveryCodes = $service->confirmEnrollment($user, $code);
        $user->refresh();

        $this->assertCount(8, $recoveryCodes);
        $this->assertNotNull($user->two_factor_confirmed_at);
        $this->assertFalse($service->verifyTotp($user, $code));

        foreach ($recoveryCodes as $recoveryCode) {
            $this->assertStringNotContainsString(
                $recoveryCode,
                (string) $user->two_factor_recovery_codes,
            );
        }

        $this->assertTrue($service->consumeRecoveryCode($user, $recoveryCodes[0]));
        $this->assertFalse($service->consumeRecoveryCode($user, $recoveryCodes[0]));
    }

    public function test_disabling_two_factor_removes_every_secret(): void
    {
        $user = User::factory()->create();
        $service = app(TwoFactorService::class);
        $service->beginEnrollment($user);

        $service->disable($user);
        $user->refresh();

        $this->assertNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_recovery_codes);
        $this->assertNull($user->two_factor_confirmed_at);
        $this->assertNull($user->two_factor_last_used_timestep);
    }
}
