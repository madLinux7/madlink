<?php

declare(strict_types=1);

namespace App\Console\Commands\superadmin;

use App\Models\User;
use App\Services\AuthenticationStateService;
use App\Services\SecurityAuditService;
use App\Services\TwoFactorService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('superadmin:reset-totp')]
#[Description('Interactively reset the permanent superadmin TOTP configuration')]
class ResetSuperadminTotp extends Command
{
    protected $hidden = true;

    public function handle(
        TwoFactorService $twoFactor,
        AuthenticationStateService $authenticationState,
        SecurityAuditService $audit,
    ): int {
        $user = User::query()->where('role', 'superadmin')->first();
        if ($user === null) {
            $this->error('No superadmin account exists.');

            return self::FAILURE;
        }

        if (! $this->confirm("Clear TOTP and recovery codes for {$user->email}?")) {
            return self::FAILURE;
        }

        $twoFactor->disable($user);
        $authenticationState->rotate($user);
        $audit->record('console.superadmin_totp_reset', null, $user);
        $this->info('Superadmin TOTP reset.');

        return self::SUCCESS;
    }
}
