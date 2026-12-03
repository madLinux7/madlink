<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\AccountRole;
use App\Models\User;

class UserPolicy
{
    public function manageEmployees(User $user): bool
    {
        return $user->isAccountOwner();
    }

    public function manageEmployee(User $user, User $employee): bool
    {
        return (
            $user->isAccountOwner()
            && $employee->role === AccountRole::Employee
            && $employee->account_owner_id === $user->id
        );
    }

    public function viewAny(User $user): bool
    {
        return $user->isSuperadmin();
    }

    public function view(User $user, User $account): bool
    {
        return $user->isSuperadmin();
    }

    public function create(User $user): bool
    {
        return $user->isSuperadmin();
    }

    public function update(User $user, User $account): bool
    {
        return $user->isSuperadmin();
    }

    public function viewLimits(User $user, User $account): bool
    {
        return $user->isSuperadmin() && $account->isAccountOwner();
    }

    public function updateLimits(User $user, User $account): bool
    {
        return $user->isSuperadmin() && $account->isAccountOwner() && ! $account->isSuperadmin();
    }

    public function delete(User $user, User $account): bool
    {
        return $user->isSuperadmin();
    }
}
