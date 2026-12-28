<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AccountRole;
use App\Observers\PageQrCodeObserver;
use App\Services\AccountQuotaService;
use App\Services\CssSanitizer;
use App\Services\MediaCatalogService;
use App\Theming\ValidThemeScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;
use Override;

#[Fillable([
    'owner_user_id',
    'slug',
    'title',
    'bio',
    'image_path',
    'background_path',
    'theme',
    'theme_config',
    'custom_css',
    'social_links',
    'support_links',
    'seo_title',
    'seo_description',
    'og_image_path',
    'is_published',
    'custom_domain',
    'forward_utms',
])]
#[ObservedBy([PageQrCodeObserver::class])]
class Page extends Model
{
    /** The parts of the page content that are saved and versioned on their own. */
    public const array CONTENT_AREAS = ['profile', 'design', 'support', 'links', 'legal'];

    use HasFactory, HasUlids;

    #[Override]
    protected static function booted(): void
    {
        static::saving(function (Page $page): void {
            if (! $page->exists || $page->isDirty('owner_user_id')) {
                if (! User::query()->whereKey($page->owner_user_id)
                    ->whereIn('role', [AccountRole::Owner, AccountRole::Superadmin])->exists()) {
                    throw new LogicException('A page must belong to an owner or superadmin.');
                }
            }
        });
        static::saved(function (Page $page): void {
            if (
                $page->wasChanged(['image_path', 'background_path', 'og_image_path', 'theme_config'])
                || $page->wasRecentlyCreated
            ) {
                app(MediaCatalogService::class)->syncPage($page);
            }
        });
        // Boot-wide global scope: faulty-theme pages are hidden from every
        // query by default. Bypassed explicitly where authorized accounts or the public
        // page renderer need to reach them (see ValidThemeScope docblock).
        static::addGlobalScope(new ValidThemeScope);
    }

    /** @return array<string, int> the version of each part of the content */
    public function revisions(): array
    {
        return collect(self::CONTENT_AREAS)->mapWithKeys(fn (string $area): array => [
            $area => (int) $this->{$area.'_revision'},
        ])->all();
    }

    /**
     * Route binding bypasses ValidThemeScope so the authenticated API (always
     * policy-checked) can resolve faulty-theme pages.
     */
    #[Override]
    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        return $query
            ->withoutGlobalScope(ValidThemeScope::class)
            ->where($field ?? $this->getRouteKeyName(), $value);
    }

    #[Override]
    public function save(array $options = []): bool
    {
        return app(AccountQuotaService::class)->transaction(
            $this->owner_user_id,
            fn (): bool => parent::save($options),
        );
    }

    #[Override]
    protected function casts(): array
    {
        return [
            'theme_config' => 'json',
            'social_links' => 'json',
            'support_links' => 'json',
            'is_published' => 'boolean',
            'forward_utms' => 'boolean',
            'profile_revision' => 'integer',
            'design_revision' => 'integer',
            'support_revision' => 'integer',
            'links_revision' => 'integer',
            'legal_revision' => 'integer',
        ];
    }

    protected function customCss(): Attribute
    {
        return Attribute::make(set: fn (?string $value): ?string => $value === null
            ? null
            : (app(CssSanitizer::class)->sanitizeStylesheet($value) ?: null));
    }

    public function publicUrl(): string
    {
        return rtrim((string) config('app.url'), '/').'/'.rawurlencode($this->slug);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function links(): HasMany
    {
        return $this->hasMany(Link::class);
    }

    public function legals(): BelongsToMany
    {
        return $this->belongsToMany(Legal::class, 'page_legal_map')->withTimestamps();
    }

    public function accessGrants(): HasMany
    {
        return $this->hasMany(PageAccess::class);
    }

    public function temporaryAssets(): HasMany
    {
        return $this->hasMany(TemporaryAsset::class);
    }

    public function users(): BelongsToMany
    {
        return $this
            ->belongsToMany(User::class, 'page_user_permissions')
            ->using(PageAccess::class)
            ->withPivot([
                'id',
                'profile',
                'design',
                'links',
                'support',
                'analytics',
                'can_change_slug',
            ])
            ->withTimestamps();
    }

    /** Get the first (primary) assigned legal configuration. */
    public function legal(): ?Legal
    {
        return $this->legals->first();
    }

    public function pageViews(): HasMany
    {
        return $this->hasMany(PageView::class);
    }
}
