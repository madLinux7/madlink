<?php

declare(strict_types=1);

namespace App\Theming\Manifest;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class NonBlankValue implements ValidationRule
{
    public bool $implicit = true;

    #[\Override]
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && trim($value) === '') {
            $fail('The :attribute must not be a blank string.');
        }
    }
}
