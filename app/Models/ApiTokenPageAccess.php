<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PageAccessLevel;
use Database\Factories\ApiTokenPageAccessFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/** What an adjusted API token may do on one page. A row exists only while it grants something. */
#[Table('api_token_page_access')]
#[Fillable([
    'api_token_id',
    'page_id',
    'profile',
    'design',
    'links',
    'support',
    'analytics',
    'media',
    'can_change_slug',
    'can_upload_images',
])]
class ApiTokenPageAccess extends Model
{
    /** @use HasFactory<ApiTokenPageAccessFactory> */
    use HasFactory, HasUlids;

    protected $attributes = [
        'profile' => PageAccessLevel::None->value,
        'design' => PageAccessLevel::None->value,
        'links' => PageAccessLevel::None->value,
        'support' => PageAccessLevel::None->value,
        'analytics' => PageAccessLevel::None->value,
        'media' => PageAccessLevel::None->value,
        'can_change_slug' => false,
        'can_upload_images' => false,
    ];

    #[Override]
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
            'can_upload_images' => 'boolean',
        ];
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }
}
