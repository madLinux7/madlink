<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'page_id',
    'kind',
    'disk',
    'path',
    'key',
    'mime_type',
    'size',
    'is_public',
    'expires_at',
    'account_owner_id',
    'reserved_bytes',
    'media_id',
    'original_name',
])]
class TemporaryAsset extends Model
{
    use HasUlids;

    #[\Override]
    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
            'expires_at' => 'datetime',
            'size' => 'integer',
            'reserved_bytes' => 'integer',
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
}
