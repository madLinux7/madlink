<?php

declare(strict_types=1);

namespace App\Rules;

use App\Services\CssSanitizer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

readonly class SafeStylesheet implements ValidationRule
{
    public function __construct(
        private CssSanitizer $sanitizer = new CssSanitizer,
    ) {}

    #[\Override]
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && ! $this->sanitizer->isSafeStylesheet($value)) {
            $fail('The :attribute contains unsafe or malformed CSS.');
        }
    }
}
