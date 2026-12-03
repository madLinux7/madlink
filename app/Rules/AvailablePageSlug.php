<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class AvailablePageSlug implements ValidationRule
{
    public function __construct(private readonly ?string $currentSlug = null) {}

    public static function isReserved(string $slug): bool
    {
        return config('dashboard.host') === null && strcasecmp($slug, 'dashboard') === 0;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && $value !== $this->currentSlug && self::isReserved($value)) {
            $fail('validation.not_in')->translate();
        }
    }
}
