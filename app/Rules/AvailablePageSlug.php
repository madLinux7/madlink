<?php

declare(strict_types=1);

namespace App\Rules;

use App\Enums\LegalType;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class AvailablePageSlug implements ValidationRule
{
    public function __construct(private readonly ?string $currentSlug = null) {}

    /** Legal paths belong to the instance legal pages; `dashboard` only while the dashboard shares the public host. */
    public static function isReserved(string $slug): bool
    {
        return \in_array(strtolower($slug), LegalType::publicPaths(), true)
            || (config('dashboard.host') === null && strcasecmp($slug, 'dashboard') === 0);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (\is_string($value) && $value !== $this->currentSlug && self::isReserved($value)) {
            $fail('validation.not_in')->translate();
        }
    }
}
