<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Closure;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\RecoveryCode;
use PragmaRX\Google2FA\Google2FA;
use SensitiveParameter;

class TwoFactorService
{
    public function __construct(
        private readonly TwoFactorAuthenticationProvider $provider,
        private readonly Google2FA $google2fa,
        private readonly UserSecurityLock $securityLock,
    ) {}

    /**
     * @return array{secret: string, provisioning_uri: string, qr_svg: string}
     */
    public function beginEnrollment(User $user): array
    {
        return $this->locked($user, fn (User $fresh): array => $this->beginEnrollmentLocked($fresh));
    }

    private function beginEnrollmentLocked(User $user): array
    {
        if ($user->two_factor_confirmed_at !== null) {
            throw ValidationException::withMessages(['totp' => ['An authenticator is already confirmed.']]);
        }
        $secret = $this->google2fa->generateSecretKey();
        $uri = $this->provider->qrCodeUrl(config('app.name'), $user->email, $secret);

        $user->forceFill([
            'two_factor_secret' => Crypt::encryptString($secret),
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_used_timestep' => null,
        ])->save();

        $writer = new Writer(new ImageRenderer(
            new RendererStyle(192, 0, null, null, Fill::uniformColor(
                new Rgb(255, 255, 255),
                new Rgb(26, 26, 46),
            )),
            new SvgImageBackEnd,
        ));

        return [
            'secret' => $secret,
            'provisioning_uri' => $uri,
            'qr_svg' => trim($writer->writeString($uri)),
        ];
    }

    /**
     * @return list<string>
     */
    public function confirmEnrollment(User $user, #[SensitiveParameter] string $code): array
    {
        return $this->locked($user, fn (User $fresh): array => $this->confirmEnrollmentLocked($fresh, $code));
    }

    private function confirmEnrollmentLocked(User $user, #[SensitiveParameter] string $code): array
    {
        if ($user->two_factor_secret === null || $user->two_factor_confirmed_at !== null) {
            throw ValidationException::withMessages(['code' => ['Two-factor enrollment is not pending.']]);
        }

        if (! $this->verifyTotp($user, $code)) {
            throw ValidationException::withMessages(['code' => ['The provided authentication code is invalid.']]);
        }

        $codes = $this->newRecoveryCodes();

        $user->forceFill([
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => json_encode(array_map(
                static fn (string $recoveryCode): string => Hash::make($recoveryCode),
                $codes,
            ), JSON_THROW_ON_ERROR),
        ])->save();

        return $codes;
    }

    public function verifyTotp(User $user, #[SensitiveParameter] string $code): bool
    {
        return $this->locked($user, fn (User $fresh): bool => $this->verifyTotpLocked($fresh, $code));
    }

    private function verifyTotpLocked(User $user, #[SensitiveParameter] string $code): bool
    {
        if ($user->two_factor_secret === null) {
            return false;
        }

        $secret = Crypt::decryptString($user->two_factor_secret);
        $verification = $this->google2fa->verifyKeyNewer(
            $secret,
            $code,
            $user->two_factor_last_used_timestep,
        );

        if ($verification === false) {
            return false;
        }

        $timestep = \is_int($verification)
            ? $verification
            : $this->google2fa->getTimestamp();

        $user->forceFill(['two_factor_last_used_timestep' => $timestep])->save();
        $user->setAttribute('two_factor_last_used_timestep', $timestep);

        return true;
    }

    public function consumeRecoveryCode(User $user, #[SensitiveParameter] string $code): bool
    {
        return $this->locked($user, fn (User $fresh): bool => $this->consumeRecoveryCodeLocked($fresh, $code));
    }

    private function consumeRecoveryCodeLocked(User $user, #[SensitiveParameter] string $code): bool
    {
        $hashes = json_decode($user->two_factor_recovery_codes ?? '[]', true);

        foreach ($hashes as $index => $hash) {
            if (! \is_string($hash) || ! Hash::check($code, $hash)) {
                continue;
            }

            unset($hashes[$index]);
            $user->forceFill([
                'two_factor_recovery_codes' => json_encode(array_values($hashes), JSON_THROW_ON_ERROR),
            ])->save();

            return true;
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public function regenerateRecoveryCodes(User $user): array
    {
        return $this->locked($user, fn (User $fresh): array => $this->regenerateRecoveryCodesLocked($fresh));
    }

    private function regenerateRecoveryCodesLocked(User $user): array
    {
        $codes = $this->newRecoveryCodes();

        $user->forceFill([
            'two_factor_recovery_codes' => json_encode(array_map(
                static fn (string $code): string => Hash::make($code),
                $codes,
            ), JSON_THROW_ON_ERROR),
        ])->save();

        return $codes;
    }

    public function disable(User $user): void
    {
        $this->locked(
            $user,
            function (User $fresh): void {
                $this->disableLocked($fresh);
            },
            false,
        );
    }

    private function disableLocked(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_used_timestep' => null,
        ])->save();
    }

    /**
     * @template T
     *
     * @param  Closure(User): T  $operation
     * @return T
     */
    private function locked(User $user, Closure $operation, bool $requireActive = true): mixed
    {
        return $this->securityLock->run(
            $user->id,
            function (User $fresh) use ($user, $operation): mixed {
                $result = $operation($fresh);
                $user->setRawAttributes($fresh->getAttributes(), true);

                return $result;
            },
            $user->authentication_version,
            $requireActive,
        );
    }

    /** @return list<string> */
    private function newRecoveryCodes(): array
    {
        return collect(range(1, 8))
            ->map(static fn (): string => RecoveryCode::generate())
            ->all();
    }
}
