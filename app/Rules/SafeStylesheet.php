<?php

declare(strict_types=1);

namespace App\Rules;

use App\Services\CssSanitizer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Override;

readonly class SafeStylesheet implements ValidationRule
{
    public function __construct(
        private CssSanitizer $sanitizer = new CssSanitizer,
        private int $maxLength = 10_000,
    ) {}

    #[Override]
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! \is_string($value) || trim($value) === '') {
            return;
        }

        $sanitized = $this->sanitizer->sanitizeStylesheet($value);

        if ($sanitized === '') {
            $fail('The :attribute contains unsafe or malformed CSS.');
        } elseif (mb_strlen($sanitized) > $this->maxLength) {
            // The column stores the formatted form, and saves send it back: it must pass this rule again.
            $fail("The :attribute is longer than {$this->maxLength} characters once formatted.");
        }
    }
}
