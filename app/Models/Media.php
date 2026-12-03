<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table('media')]
#[Fillable([
    'account_owner_id',
    'uploader_id',
    'disk',
    'path',
    'display_name',
    'mime_type',
    'bytes',
    'width',
    'height',
    'public_access_id',
    'pending_deletion_at',
])]
class Media extends Model
{
    use HasUlids;

    #[\Override]
    protected static function booted(): void
    {
        static::creating(function (Media $media): void {
            $media->public_access_id ??= bin2hex(random_bytes(32));
        });
    }

    #[\Override]
    protected function casts(): array
    {
        return ['bytes' => 'integer', 'width' => 'integer', 'height' => 'integer'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'account_owner_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploader_id');
    }

    public function usages(): HasMany
    {
        return $this->hasMany(MediaUsage::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(TemporaryAsset::class);
    }
}
