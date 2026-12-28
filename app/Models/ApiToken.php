<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TokenAbility;
use Database\Factories\ApiTokenFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Sanctum\PersonalAccessToken;
use Override;

#[Table('personal_access_tokens')]
#[Fillable(['mirrors_global_permissions', 'mirrors_page_access'])]
class ApiToken extends PersonalAccessToken
{
    /** @use HasFactory<ApiTokenFactory> */
    use HasFactory;

    protected $attributes = [
        'mirrors_global_permissions' => true,
        'mirrors_page_access' => true,
    ];

    #[Override]
    protected function casts(): array
    {
        return [
            'mirrors_global_permissions' => 'boolean',
            'mirrors_page_access' => 'boolean',
        ];
    }

    public function pageAccesses(): HasMany
    {
        return $this->hasMany(ApiTokenPageAccess::class);
    }

    /** Compares exact values, so Sanctum's default ability `*` grants no right that needs a tick. */
    public function allows(TokenAbility $ability): bool
    {
        return $this->mirrors_global_permissions && ! $ability->needsTick()
            || \in_array($ability->value, $this->abilities ?? [], true);
    }
}
