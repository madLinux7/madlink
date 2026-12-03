<?php

declare(strict_types=1);

namespace App\Rules;

use App\Models\Page;
use App\Theming\ValidThemeScope;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final readonly class AccountPageGrant implements ValidationRule
{
    public function __construct(
        private ?string $accountOwnerId,
    ) {}

    #[\Override]
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (
            $this->accountOwnerId === null
            || ! Page::withoutGlobalScope(ValidThemeScope::class)
                ->whereKey($value)->where('owner_user_id', $this->accountOwnerId)->exists()
        ) {
            $fail('Page access may only be granted to an employee of the page owner.');
        }
    }
}
