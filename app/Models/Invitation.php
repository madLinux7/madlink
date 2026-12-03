<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AccountRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'email',
    'open_email',
    'role',
    'account_owner_id',
    'invited_by',
    'locale',
    'page_access',
    'token_hash',
    'expires_at',
    'revoked_at',
    'accepted_at',
])]
#[Hidden(['token_hash', 'open_email'])]
class Invitation extends Model
{
    use HasUlids;

    #[\Override]
    protected function casts(): array
    {
        return [
            'role' => AccountRole::class,
            'page_access' => 'array',
            'expires_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'accepted_at' => 'immutable_datetime',
        ];
    }

    public function scopePending(Builder $query): void
    {
        $query->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now());
    }

    public function status(): string
    {
        return match (true) {
            $this->accepted_at !== null => 'accepted',
            $this->revoked_at !== null => 'revoked',
            $this->expires_at->lessThanOrEqualTo(now()) => 'expired',
            default => 'pending',
        };
    }
}
