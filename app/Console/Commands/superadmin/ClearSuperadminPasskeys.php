<?php

declare(strict_types=1);

namespace App\Console\Commands\superadmin;

use App\Models\User;
use App\Services\AuthenticationStateService;
use App\Services\SecurityAuditService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('superadmin:clear-passkeys')]
#[Description('Interactively clear every permanent superadmin passkey')]
class ClearSuperadminPasskeys extends Command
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

        if (! $this->confirm("Clear every passkey for {$user->email}?")) {
            return self::FAILURE;
        }

        $count = $user->passkeys()->delete();
        $authenticationState->rotate($user);
        $audit->record('console.superadmin_passkeys_cleared', null, $user, ['count' => $count]);
        $this->info("Cleared {$count} passkeys.");

        return self::SUCCESS;
    }
}
