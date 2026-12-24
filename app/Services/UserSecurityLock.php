<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;

class UserSecurityLock
{
    /** @template T @param Closure(User): T $operation @return T */
    public function run(string $id, Closure $operation, ?int $expectedVersion = null, bool $requireActive = true): mixed
    {
        return DB::transaction(function () use ($id, $operation, $expectedVersion, $requireActive): mixed {
            User::query()
                ->whereKey($id)
                ->toBase()
                ->update(['id' => DB::raw('id')]);
            $user = User::query()->findOrFail($id);
            abort_unless(
                (! $requireActive || $user->hasActiveAccount())
                && ($expectedVersion === null || $user->authentication_version === $expectedVersion),
                401,
                'Authentication state is no longer valid.',
            );

            return $operation($user);
        }, 5);
    }
}
