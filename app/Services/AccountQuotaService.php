<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\QuotaMode;
use App\Enums\QuotaType;
use App\Exceptions\QuotaExceededException;
use App\Models\Link;
use App\Models\Page;
use App\Models\User;
use App\Theming\ValidThemeScope;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-type QuotaState array{mode: string, source: string, default_limit: int, limit: int|null, usage: int|null, remaining: int|null, usage_available: bool}
 * @phpstan-type QuotaSnapshot array{account_id: string, quotas: array<string, QuotaState>, employee_reservations_available: bool}
 */
class AccountQuotaService
{
    /**
     * @template T
     *
     * @param  Closure(User): T  $operation
     * @return T
     */
    public function transaction(string $ownerId, Closure $operation): mixed
    {
        return $this->transactionForUsers([$ownerId], function () use ($ownerId, $operation): mixed {
            $owner = User::query()->findOrFail($ownerId);

            return $operation($owner);
        });
    }

    /**
     * @template T
     * @param list<string> $userIds
     * @param Closure(): T $operation
     * @return T
     */
    public function transactionForUsers(array $userIds, Closure $operation): mixed
    {
        sort($userIds, SORT_STRING);

        return DB::transaction(function () use ($userIds, $operation): mixed {
            foreach (array_unique($userIds) as $id) {
                User::query()
                    ->whereKey($id)
                    ->toBase()
                    ->update(['id' => DB::raw('id')]);
            }

            return $operation();
        }, 5);
    }

    /** @return QuotaSnapshot */
    public function snapshot(User $user): array
    {
        return $this->transaction($user->accountOwnerId(), fn (User $owner): array => $this->forOwner($owner));
    }

    /** @return QuotaSnapshot */
    public function forOwner(User $owner): array
    {
        $pages = Page::withoutGlobalScope(ValidThemeScope::class)->where('owner_user_id', $owner->id);
        $usage = [
            'pages' => (clone $pages)->count(),
            'links' => Link::query()
                ->whereIn('page_id', (clone $pages)->select('id'))
                ->count(),
            'storage_bytes' =>
                (int) \App\Models\Media::query()->where('account_owner_id', $owner->id)->sum('bytes')
                    + (int) \App\Models\TemporaryAsset::query()->where('account_owner_id', $owner->id)->sum(
                        'reserved_bytes',
                    ),
            'employees' =>
                $owner->employees()->count()
                    + \App\Models\Invitation::query()
                        ->pending()
                        ->where('role', 'employee')
                        ->where('account_owner_id', $owner->id)
                        ->count(),
        ];
        $quotas = [];
        foreach (QuotaType::cases() as $type) {
            $quota = $type->value;
            $defaultLimit = max(0, (int) config('madlink.quotas.'.$quota));
            $override = $owner->quota_overrides[$quota] ?? [];
            $mode = $owner->isSuperadmin() ? QuotaMode::Unlimited : QuotaMode::from($override['mode'] ?? 'inherit');
            $limit = match ($mode) {
                QuotaMode::Inherit => $defaultLimit,
                QuotaMode::Custom => $override['value'],
                QuotaMode::Unlimited => null,
            };
            $quotas[$quota] = [
                'mode' => $mode->value,
                'source' => $owner->isSuperadmin()
                    ? 'superadmin'
                    : ($mode === QuotaMode::Inherit ? 'server' : 'account'),
                'limit' => $limit,
                'default_limit' => $defaultLimit,
                'usage' => $usage[$quota],
                'remaining' => $limit === null || $usage[$quota] === null ? null : max(0, $limit - $usage[$quota]),
                'usage_available' => $usage[$quota] !== null,
            ];
        }

        $quotas['storage_bytes']['permanent'] = (int) \App\Models\Media::query()->where(
            'account_owner_id',
            $owner->id,
        )->sum('bytes');
        $quotas['storage_bytes']['reserved'] = (int) \App\Models\TemporaryAsset::query()->where(
            'account_owner_id',
            $owner->id,
        )->sum('reserved_bytes');

        return ['account_id' => $owner->id, 'quotas' => $quotas, 'employee_reservations_available' => true];
    }

    public function assertGrowth(User $owner, QuotaType $quota, int $increase): void
    {
        if ($increase <= 0) {
            return;
        }
        $state = $this->forOwner($owner)['quotas'][$quota->value];
        if ($state['limit'] !== null && $state['limit'] < ($state['usage'] + $increase)) {
            throw new QuotaExceededException($quota->value, $state['usage'], $state['limit'], $increase);
        }
    }

    /**
     * @param  array<string, array{mode: string, value?: int}>  $limits
     * @return QuotaSnapshot
     */
    public function updateLimits(User $account, array $limits): array
    {
        return $this->transaction($account->id, function (User $owner) use ($limits): array {
            $overrides = $owner->quota_overrides ?? [];
            foreach ($limits as $quota => $override) {
                if ($override['mode'] === QuotaMode::Inherit->value) {
                    unset($overrides[$quota]);
                } else {
                    $overrides[$quota] = $override['mode'] === QuotaMode::Custom->value
                        ? ['mode' => QuotaMode::Custom->value, 'value' => (int) $override['value']] : [
                            'mode' => QuotaMode::Unlimited->value,
                        ];
                }
            }
            $owner->forceFill(['quota_overrides' => $overrides])->save();

            return $this->forOwner($owner);
        });
    }
}
