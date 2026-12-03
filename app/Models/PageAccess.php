<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PageAccessLevel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

#[Fillable([
    'user_id',
    'page_id',
    'profile',
    'design',
    'links',
    'support',
    'analytics',
    'media',
    'can_change_slug',
])]
class PageAccess extends Pivot
{
    use HasUlids;

    protected $attributes = ['media' => 'none'];

    protected $table = 'page_user_permissions';

    #[\Override]
    protected function casts(): array
    {
        return [
            'profile' => PageAccessLevel::class,
            'design' => PageAccessLevel::class,
            'links' => PageAccessLevel::class,
            'support' => PageAccessLevel::class,
            'analytics' => PageAccessLevel::class,
            'media' => PageAccessLevel::class,
            'can_change_slug' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    public function hasEffectiveCapability(): bool
    {
        return (
            $this->profile->allowsRead()
            || $this->design->allowsRead()
            || $this->links->allowsRead()
            || $this->support->allowsRead()
            || $this->analytics->allowsRead()
            || $this->media->allowsRead()
            || $this->can_change_slug
        );
    }
}
