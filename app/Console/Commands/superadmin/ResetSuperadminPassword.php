<?php

declare(strict_types=1);

namespace App\Console\Commands\superadmin;

use App\Models\User;
use App\Services\AuthenticationStateService;
use App\Services\SecurityAuditService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('superadmin:reset-password')]
#[Description('Interactively reset the permanent superadmin password')]
class ResetSuperadminPassword extends Command
{
    protected $hidden = true;

    public function handle(
        AuthenticationStateService $authenticationState,
        SecurityAuditService $audit,
    ): int {
        $user = User::query()->where('role', 'superadmin')->first();
        if ($user === null) {
            $this->error('No superadmin account exists.');

            return self::FAILURE;
        }

        $password = (string) $this->secret('New password (minimum 8 characters)');
        $confirmation = (string) $this->secret('Confirm new password');

        if (mb_strlen($password) < 8 || ! hash_equals($password, $confirmation)) {
            $this->error('Passwords must match and contain at least 8 characters.');

            return self::FAILURE;
        }

        if (! $this->confirm("Reset the password for {$user->email}?")) {
            return self::FAILURE;
        }

        $user->update(['password' => $password]);
        $authenticationState->rotate($user);
        $audit->record('console.superadmin_password_reset', null, $user);
        $this->info('Superadmin password reset.');

        return self::SUCCESS;
    }
}
