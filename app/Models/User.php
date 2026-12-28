<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AccountRole;
use App\Enums\PageAccessLevel;
use App\Notifications\PasswordRecoveryNotification;
use App\Services\EmailAddress;
use App\Theming\ValidThemeScope;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Sanctum\HasApiTokens;
use LogicException;
use Override;
use SensitiveParameter;

#[Fillable([
    'name',
    'email',
    'email_verified_at',
    'password',
    'locale',
    'oauth_provider',
    'oauth_id',
    'last_visited_page_id',
    'role',
    'account_owner_id',
    'is_active',
    'authentication_version',
    'two_factor_secret',
    'two_factor_recovery_codes',
    'two_factor_confirmed_at',
    'two_factor_last_used_timestep',
])]
#[Hidden([
    'password',
    'remember_token',
    'two_factor_secret',
    'two_factor_recovery_codes',
    'two_factor_last_used_timestep',
])]
class User extends Authenticatable implements HasLocalePreference, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasUlids, Notifiable, PasskeyAuthenticatable;

    protected $attributes = [
        'authentication_version' => 1,
        'role' => AccountRole::Owner->value,
        'account_owner_id' => null,
    ];

    protected function email(): Attribute
    {
        return Attribute::make(set: fn (string $value): string => EmailAddress::normalize($value));
    }

    #[Override]
    public function sendPasswordResetNotification(#[SensitiveParameter] $token): void
    {
        $this->notify(new PasswordRecoveryNotification($token)->locale($this->preferredLocale()));
    }

    #[Override]
    public function preferredLocale(): string
    {
        return \in_array($this->locale, ['de', 'en'], true) ? $this->locale : 'en';
    }

    #[Override]
    protected static function booted(): void
    {
        static::saving(function (User $user): void {
            if ($user->exists && ($user->isDirty('role') || $user->isDirty('account_owner_id'))) {
                throw new LogicException('Existing roles and account membership cannot be changed.');
            }

            if (! $user->exists) {
                if ($user->isAccountOwner()) {
                    if ($user->account_owner_id !== null) {
                        throw new LogicException('Account owners cannot belong to another owner.');
                    }
                } elseif (
                    $user->account_owner_id === null
                    || ! self::query()
                        ->whereKey($user->account_owner_id)
                        ->whereIn('role', [AccountRole::Owner, AccountRole::Superadmin])
                        ->exists()
                ) {
                    throw new LogicException('Employees require an owner or superadmin account.');
                }
            }
        });
        static::updating(function (User $user): void {
            if ($user->getRawOriginal('role') !== AccountRole::Superadmin->value) {
                return;
            }

            if ($user->isDirty('role') || $user->isDirty('is_active') && ! $user->is_active) {
                throw new LogicException('The permanent superadmin cannot be demoted or disabled.');
            }
        });

        static::deleting(function (User $user): void {
            if ($user->role === AccountRole::Superadmin) {
                throw new LogicException('The permanent superadmin cannot be deleted.');
            }
            if (
                $user->isAccountOwner()
                && (
                    $user->ownedPages()->exists()
                    || $user->employees()->exists()
                    || Invitation::query()->pending()->where('account_owner_id', $user->id)->exists()
                )
            ) {
                throw new LogicException('An owner with pages or employees cannot be deleted.');
            }
        });
    }

    #[Override]
    protected function casts(): array
    {
        return [
            'quota_overrides' => 'array',
            'password' => 'hashed',
            'role' => AccountRole::class,
            'is_active' => 'boolean',
            'authentication_version' => 'integer',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_last_used_timestep' => 'integer',
        ];
    }

    /** The stored API token this request signed in with, or null for a dashboard session. */
    public function apiToken(): ?ApiToken
    {
        $token = $this->currentAccessToken();

        return $token instanceof ApiToken && $token->exists ? $token : null;
    }

    public function isSuperadmin(): bool
    {
        return $this->role === AccountRole::Superadmin;
    }

    public function isAccountOwner(): bool
    {
        return \in_array($this->role, [AccountRole::Superadmin, AccountRole::Owner], true);
    }

    /**
     * Whether the account may sign in and act. A disabled owner locks out the
     * employees too, while their own status stays unchanged for a later unlock.
     */
    public function hasActiveAccount(): bool
    {
        return $this->is_active
            && ($this->isAccountOwner() || $this->accountOwner()->where('is_active', true)->exists());
    }

    public function canInstallThemes(): bool
    {
        return $this->isSuperadmin() || $this->isAccountOwner() && ($this->globalPermissions?->theme_install ?? false);
    }

    public function canUninstallThemes(): bool
    {
        return $this->isSuperadmin() || $this->isAccountOwner() && ($this->globalPermissions?->theme_uninstall ?? false);
    }

    /** @return array{install: bool, uninstall: bool} */
    public function effectiveGlobalThemeCapabilities(): array
    {
        return ['install' => $this->canInstallThemes(), 'uninstall' => $this->canUninstallThemes()];
    }

    public function accountOwnerId(): string
    {
        return $this->isAccountOwner() ? $this->id : $this->account_owner_id;
    }

    public function ownsPage(Page $page): bool
    {
        return $this->isAccountOwner() && $page->owner_user_id === $this->id;
    }

    public function belongsToPageAccount(Page $page): bool
    {
        return $page->owner_user_id === $this->accountOwnerId();
    }

    public function canReceivePageAccess(Page $page): bool
    {
        return
            $this->role === AccountRole::Employee
            && $this->account_owner_id !== null
            && $this->belongsToPageAccount($page);
    }

    public function visiblePages(): Builder
    {
        $query = Page::withoutGlobalScope(ValidThemeScope::class);
        if ($this->isSuperadmin()) {
            return $query;
        }

        $query->where('owner_user_id', $this->accountOwnerId());
        if (! $this->isAccountOwner()) {
            $query->whereHas('accessGrants', fn (Builder $grants) => $grants->where('user_id', $this->id));
        }

        return $query;
    }

    public function globalPermissions(): HasOne
    {
        return $this->hasOne(GlobalUserPermission::class);
    }

    public function accountOwner(): BelongsTo
    {
        return $this->belongsTo(self::class, 'account_owner_id');
    }

    public function employees(): HasMany
    {
        return $this->hasMany(self::class, 'account_owner_id');
    }

    public function ownedPages(): HasMany
    {
        return $this->hasMany(Page::class, 'owner_user_id')->withoutGlobalScope(ValidThemeScope::class);
    }

    public function pages(): BelongsToMany
    {
        return $this
            ->belongsToMany(Page::class, 'page_user_permissions')
            ->using(PageAccess::class)
            ->withPivot([
                'id',
                'profile',
                'design',
                'links',
                'support',
                'analytics',
                'media',
                'can_change_slug',
            ])
            ->withTimestamps();
    }

    public function pageAccesses(): HasMany
    {
        return $this->hasMany(PageAccess::class);
    }

    public function securityAudits(): HasMany
    {
        return $this->hasMany(SecurityAudit::class, 'actor_user_id');
    }

    /**
     * @return array{create: bool, edit: bool, delete: bool}
     */
    public function effectiveGlobalLegalCapabilities(): array
    {
        if ($this->isSuperadmin()) {
            return ['create' => true, 'edit' => true, 'delete' => true];
        }

        $permissions = $this->globalPermissions;
        $delete = $permissions?->legal_delete ?? false;
        $create = $permissions?->legal_create || $delete;

        return [
            'create' => $create,
            'edit' => $permissions?->legal_edit || $create,
            'delete' => $delete,
        ];
    }

    /** @return array{edit: bool} */
    public function effectiveGlobalInfrastructureCapabilities(): array
    {
        return [
            'edit' => $this->isSuperadmin() || ($this->globalPermissions?->infrastructure_edit ?? false),
        ];
    }

    /**
     * Assigning instance-wide legal texts also lets a user change them, so it
     * holds only together with the right to edit legal texts.
     *
     * @return array{edit: bool}
     */
    public function effectiveGlobalInstanceWideLegalsCapabilities(): array
    {
        return [
            'edit' => $this->isSuperadmin()
                || (($this->globalPermissions?->instance_wide_legals_edit ?? false) && $this->effectiveGlobalLegalCapabilities()['edit']),
        ];
    }

    public function hasAnyEffectiveCapability(): bool
    {
        if ($this->isAccountOwner() || collect($this->effectiveGlobalLegalCapabilities())->contains(true) || collect($this->effectiveGlobalInfrastructureCapabilities())->contains(true)) {
            return true;
        }

        return $this
            ->pageAccesses()
            ->whereHas('page', fn (Builder $pages) => $pages->withoutGlobalScope(ValidThemeScope::class)->where(
                'owner_user_id',
                $this->accountOwnerId(),
            ))
            ->where(function ($query): void {
                $query
                    ->where('profile', '!=', PageAccessLevel::None->value)
                    ->orWhere('design', '!=', PageAccessLevel::None->value)
                    ->orWhere('links', '!=', PageAccessLevel::None->value)
                    ->orWhere('support', '!=', PageAccessLevel::None->value)
                    ->orWhere('analytics', '!=', PageAccessLevel::None->value)
                    ->orWhere('media', '!=', PageAccessLevel::None->value)
                    ->orWhere('can_change_slug', true);
            })
            ->exists();
    }

    public function hasPageCapability(Page $page, string $scope, bool $write = false): bool
    {
        if ($this->isSuperadmin() || $this->ownsPage($page)) {
            return true;
        }
        if (! $this->belongsToPageAccount($page)) {
            return false;
        }

        /** @var PageAccess|null $access */
        $access = $this->pageAccesses()->whereBelongsTo($page)->first();
        if ($access === null) {
            return false;
        }

        $level = $access->{$scope};

        return $write ? $level->allowsWrite() : $level->allowsRead();
    }
}
