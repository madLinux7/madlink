<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Legal;
use App\Models\User;

class LegalPolicy
{
    public function before(User $user): ?bool
    {
        return $user->isSuperadmin() ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return collect($user->effectiveGlobalLegalCapabilities())->contains(true);
    }

    public function view(User $user, Legal $legal): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->effectiveGlobalLegalCapabilities()['create'];
    }

    public function update(User $user, Legal $legal): bool
    {
        return $user->effectiveGlobalLegalCapabilities()['edit'];
    }

    public function delete(User $user, Legal $legal): bool
    {
        return $user->effectiveGlobalLegalCapabilities()['delete'] && ! $legal->pages()->exists();
    }
}
