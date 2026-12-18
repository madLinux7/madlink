<?php

declare(strict_types=1);

namespace App\Rules;

use App\Services\CssSanitizer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Override;

readonly class SafeCssDeclarations implements ValidationRule
{
    public function __construct(
        private CssSanitizer $sanitizer = new CssSanitizer,
        private int $maxLength = 2_000,
    ) {}

    #[Override]
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! \is_string($value) || trim($value) === '') {
            return;
        }

        $sanitized = $this->sanitizer->sanitizeDeclarations($value);

        if ($sanitized === '') {
            $fail('The :attribute contains unsafe or unsupported CSS declarations.');
        } elseif (mb_strlen($sanitized) > $this->maxLength) {
            // The column stores the formatted form, and saves send it back: it must pass this rule again.
            $fail("The :attribute is longer than {$this->maxLength} characters once formatted.");
        }
    }
}
