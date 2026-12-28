<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\AccountQuotaService;
use App\Services\CssSanitizer;
use App\Services\MediaCatalogService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

#[Fillable([
    'title',
    'url',
    'thumbnail_path',
    'thumbnail_position',
    'thumbnail_type',
    'favicon_path',
    'favicon_position',
    'title_position',
    'hide_title',
    'is_top',
    'custom_css',
    'design_presets',
    'sort_order',
    'is_visible',
    'schedule_start',
    'schedule_end',
])]
class Link extends Model
{
    use HasFactory, HasUlids;

    public const array FAVICON_POSITIONS = ['top-left', 'top-right', 'none'];

    public const array TITLE_POSITIONS = ['center', 'top', 'bottom'];

    public const array THUMBNAIL_POSITIONS = ['left', 'right', 'none'];

    public const array THUMBNAIL_TYPES = ['rect', 'round', 'rounded'];

    public const URL_PATTERN = '/^(https?:\/\/|ftp:\/\/|sftp:\/\/|mailto:|tel:|sms:|geo:|bitcoin:|monero:|xmr:|ethereum:|solana:|litecoin:|dogecoin:|web\+cardano:|tg:|viber:|whatsapp:|signal:|facetime:|skype:|zoom:|slack:|discord:|steam:|magnet:\?|ipfs:|ipns:).+/i';

    #[Override]
    protected static function booted(): void
    {
        static::saved(function (Link $link): void {
            if ($link->wasChanged('thumbnail_path') || $link->wasRecentlyCreated) {
                app(MediaCatalogService::class)->syncLink($link);
            }
        });
    }

    #[Override]
    public function save(array $options = []): bool
    {
        $ownerId = Page::withoutGlobalScopes()->findOrFail($this->page_id)->owner_user_id;

        return app(AccountQuotaService::class)->transaction($ownerId, fn (): bool => parent::save(
            $options,
        ));
    }

    #[Override]
    protected function casts(): array
    {
        return [
            'is_top' => 'boolean',
            'hide_title' => 'boolean',
            'is_visible' => 'boolean',
            'sort_order' => 'integer',
            'design_presets' => 'json',
            'schedule_start' => 'datetime',
            'schedule_end' => 'datetime',
        ];
    }

    #[Scope]
    protected function publiclyVisible(Builder $query): void
    {
        $now = now();

        $query
            ->where('is_visible', true)
            ->where(function (Builder $query) use ($now): void {
                $query->whereNull('schedule_start')->orWhere('schedule_start', '<=', $now);
            })
            ->where(function (Builder $query) use ($now): void {
                $query->whereNull('schedule_end')->orWhere('schedule_end', '>=', $now);
            });
    }

    protected function scheduleStart(): Attribute
    {
        return Attribute::make(set: fn (mixed $value): ?string => $this->scheduleDate($value));
    }

    protected function scheduleEnd(): Attribute
    {
        return Attribute::make(set: fn (mixed $value): ?string => $this->scheduleDate($value));
    }

    protected function customCss(): Attribute
    {
        return Attribute::make(set: fn (?string $value): ?string => $value === null
            ? null
            : (app(CssSanitizer::class)->sanitizeDeclarations($value) ?: null));
    }

    private function scheduleDate(mixed $value): ?string
    {
        return $value === null ? null : $this->asDateTime($value)->copy()->setTimezone(config('app.timezone'))->format($this->getDateFormat());
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    public function linkClicks(): HasMany
    {
        return $this->hasMany(LinkClick::class);
    }
}
