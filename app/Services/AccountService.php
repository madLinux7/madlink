<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AccountRole;
use App\Enums\PageAccessLevel;
use App\Enums\QuotaType;
use App\Models\Invitation;
use App\Models\Page;
use App\Models\PageAccess;
use App\Models\User;
use App\Theming\ValidThemeScope;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AccountService
{
    public function __construct(
        private readonly AccountQuotaService $quotas,
        private readonly AuthenticationStateService $authenticationState,
        private readonly SecurityAuditService $audit,
        private readonly ApiTokenService $tokens,
        private readonly RightsDelegationService $delegation,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $actor, array $data): User
    {
        $operation = function (?User $owner = null) use ($actor, $data): User {
            if ($owner !== null) {
                $this->quotas->assertGrowth($owner, QuotaType::Employees, 1);
            }
            $legalCapabilities = $this->normalizeLegalCapabilities([
                'create' => $data['legal_create'] ?? false,
                'edit' => $data['legal_edit'] ?? false,
                'delete' => $data['legal_delete'] ?? false,
            ]);

            $account = User::create([
                ...Arr::only($data, [
                    'name',
                    'email',
                    'password',
                ]),
                'is_active' => false,
                'role' => AccountRole::from($data['role']),
                'account_owner_id' => $data['account_owner_id'] ?? null,
            ]);

            $account->setRelation('globalPermissions', $account->globalPermissions()->create([
                'legal_create' => $legalCapabilities['create'],
                'legal_edit' => $legalCapabilities['edit'],
                'legal_delete' => $legalCapabilities['delete'],
            ]));

            $this->ensurePageGrantsBelongToAccount($account, $data['page_access'] ?? []);

            foreach ($data['page_access'] ?? [] as $access) {
                if ($this->accessIsEmpty($access)) {
                    continue;
                }

                PageAccess::create([
                    ...Arr::except($access, ['page_id']),
                    'page_id' => $access['page_id'],
                    'user_id' => $account->id,
                ]);
            }

            $account->update(['is_active' => $account->hasAnyEffectiveCapability()]);
            $this->audit->record('account.created', $actor, $account, [
                'is_active' => $account->is_active,
            ]);

            return $account->load('pageAccesses');
        };

        return $data['role'] === AccountRole::Employee->value
            ? $this->quotas->transaction($data['account_owner_id'], $operation)
            : DB::transaction(fn (): User => $operation());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $actor, User $account, array $data, Request $request): User
    {
        return DB::transaction(function () use ($actor, $account, $data, $request): User {
            $this->assertCurrentVersion($account, $data);
            $changes = Arr::except($data, ['password_confirmation', 'account_version']);
            $account->fill($changes)->save();
            $this->ensureEnabledAccountHasCapability($account);
            $this->assertActorMayEnable($actor, $account);

            $this->authenticationState->rotate(
                $account,
                $actor->is($account) ? $request : null,
                keepTokens: ! $account->wasChanged(['email', 'password']) && ! $this->wasDisabled($account),
            );

            $this->audit->record('account.updated', $actor, $account, [
                'fields' => array_keys($changes),
            ]);

            return $account->fresh()->load('pageAccesses');
        });
    }

    /**
     * @param array{
     *     account_version?: int|numeric-string,
     *     legal?: array{create: bool, edit: bool, delete: bool},
     *     infrastructure?: array{edit?: bool},
     *     themes?: array{install?: bool, uninstall?: bool},
     *     is_active?: bool,
     *     page_access: list<array<string, mixed>>
     * } $data
     */
    public function updatePermissions(User $actor, User $account, array $data): User
    {
        return $this->quotas->transactionForUsers([$account->id], function () use ($actor, $account, $data): User {
            $account = User::query()->findOrFail($account->id);
            $this->assertCurrentVersion($account, $data);
            $this->ensurePageGrantsBelongToAccount($account, $data['page_access']);
            $permissions = [];
            if (isset($data['legal'])) {
                $legalCapabilities = $this->normalizeLegalCapabilities($data['legal']);
                $permissions = [
                    'legal_create' => $legalCapabilities['create'],
                    'legal_edit' => $legalCapabilities['edit'],
                    'legal_delete' => $legalCapabilities['delete'],
                ];
            }

            if (\array_key_exists('infrastructure', $data)) {
                abort_unless($actor->administersInstance(), 403);
                if (\array_key_exists('edit', $data['infrastructure'])) {
                    $permissions['infrastructure_edit'] = $data['infrastructure']['edit'];
                }
            }

            $permissions = $this->withInstanceWideLegalsPermission($actor, $account, $data, $permissions);

            if (\array_key_exists('themes', $data)) {
                abort_unless($actor->administersInstance() && $account->role === AccountRole::Owner, 403);
                foreach (['install', 'uninstall'] as $capability) {
                    if (! \array_key_exists($capability, $data['themes'])) {
                        continue;
                    }

                    $permissions['theme_'.$capability] = $data['themes'][$capability];
                }
            }

            $permissions = $this->delegation->globalRights($actor, $permissions, $account);
            if ($permissions !== []) {
                $account->setRelation('globalPermissions', $account->globalPermissions()->updateOrCreate([], $permissions));
            }

            $pageIds = [];
            $existing = $account->pageAccesses()->get()->keyBy('page_id');

            foreach ($this->delegation->pageAccess($actor, $data['page_access'], $existing) as $access) {
                $pageIds[] = $access['page_id'];

                if (! \array_key_exists('media', $access)) {
                    $access['media'] = $existing->get($access['page_id'])?->media->value ?? 'none';
                }

                if ($this->accessIsEmpty($access)) {
                    $account->pageAccesses()->where('page_id', $access['page_id'])->delete();

                    continue;
                }

                PageAccess::query()->updateOrCreate(
                    ['user_id' => $account->id, 'page_id' => $access['page_id']],
                    Arr::except($access, ['page_id']),
                );
            }

            $account->pageAccesses()->whereNotIn('page_id', $pageIds)->delete();
            $this->tokens->removeLostPages($account);
            $disabled = false;
            if (\array_key_exists('is_active', $data)) {
                $account->update(['is_active' => $data['is_active']]);
                $this->ensureEnabledAccountHasCapability($account);
                $this->assertActorMayEnable($actor, $account);
                $disabled = $this->wasDisabled($account);
            } else {
                $this->deactivateWhenNoEffectiveCapability($account);
            }
            $this->authenticationState->rotate($account, keepTokens: ! $disabled);
            $this->audit->record('account.permissions_updated', $actor, $account, [
                'is_active' => $account->is_active,
            ]);

            return $account->fresh()->load('pageAccesses');
        });
    }

    public function delete(User $actor, User $account): void
    {
        $this->quotas->transaction($account->accountOwnerId(), function () use ($actor, $account): void {
            $account = User::query()->findOrFail($account->id);
            abort_if($account->isSuperadmin(), 403);
            $preview = app(AccountDeletionService::class)->preview($account);
            if (! $preview['allowed']) {
                throw ValidationException::withMessages([
                    'account' => [
                        'Resolve all deletion blockers before deleting this account.',
                        ...AccountDeletionService::describe($preview['blockers']),
                    ],
                ]);
            }

            Invitation::query()
                ->where('account_owner_id', $account->id)
                ->update(['account_owner_id' => null, 'open_email' => null, 'revoked_at' => now()]);
            $targetId = $account->id;
            $this->authenticationState->rotate($account);
            $account->delete();
            $this->audit->record('account.deleted', $actor, null, ['target_user_id' => $targetId]);
        });
    }

    /** @param list<array<string, mixed>> $grants */
    public function ensurePageGrantsBelongToAccount(User $account, array $grants): void
    {
        foreach ($grants as $grant) {
            $page = Page::withoutGlobalScope(ValidThemeScope::class)->find($grant['page_id']);
            if ($page === null || ! $account->canReceivePageAccess($page)) {
                throw ValidationException::withMessages([
                    'page_access' => ['Page access may only be granted to an employee of the page owner.'],
                ]);
            }
        }
    }

    public function ensureEnabledAccountHasCapability(User $account): void
    {
        if ($account->is_active && ! $account->hasAnyEffectiveCapability()) {
            throw ValidationException::withMessages([
                'is_active' => ['An enabled employee account must have at least one effective capability.'],
            ]);
        }
    }

    public function deactivateWhenNoEffectiveCapability(User $account): void
    {
        if ($account->is_active && ! $account->hasAnyEffectiveCapability()) {
            $account->update(['is_active' => false]);
        }
    }

    private function assertActorMayEnable(User $actor, User $account): void
    {
        if ($account->wasChanged('is_active') && $account->is_active) {
            $this->delegation->assertMayEnable($actor, $account);
        }
    }

    private function wasDisabled(User $account): bool
    {
        return $account->wasChanged('is_active') && ! $account->is_active;
    }

    /**
     * @param  array<string, mixed>  $access
     */
    public function accessIsEmpty(array $access): bool
    {
        return
            collect(PageAccess::AREAS)
                ->every(fn (string $scope): bool => ($access[$scope] ?? 'none') === PageAccessLevel::None->value)
            && ! ($access['can_change_slug'] ?? false);
    }

    /** @param array<string, mixed> $data */
    private function assertCurrentVersion(User $account, array $data): void
    {
        abort_if(
            isset($data['account_version']) && (int) $data['account_version'] !== $account->authentication_version,
            409,
            'Account information changed. Reload the page before saving.',
        );
    }

    /**
     * @param  array{create: bool, edit: bool, delete: bool}  $capabilities
     * @return array{create: bool, edit: bool, delete: bool}
     */
    private function normalizeLegalCapabilities(array $capabilities): array
    {
        $delete = $capabilities['delete'];
        $create = $capabilities['create'] || $delete;

        return [
            'create' => $create,
            'edit' => $capabilities['edit'] || $create,
            'delete' => $delete,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, bool>  $permissions
     * @return array<string, bool>
     */
    private function withInstanceWideLegalsPermission(User $actor, User $account, array $data, array $permissions): array
    {
        if (\array_key_exists('instance_wide_legals', $data)) {
            abort_unless($actor->administersInstance(), 403);
            if (\array_key_exists('edit', $data['instance_wide_legals'])) {
                $permissions['instance_wide_legals_edit'] = $data['instance_wide_legals']['edit'];
            }
        }

        $stored = $account->globalPermissions;
        $legalEdit = $permissions['legal_edit'] ?? ($stored?->legal_edit || $stored?->legal_create || $stored?->legal_delete);
        if (! $legalEdit && ($permissions['instance_wide_legals_edit'] ?? $stored?->instance_wide_legals_edit)) {
            $permissions['instance_wide_legals_edit'] = false;
        }

        return $permissions;
    }
}
