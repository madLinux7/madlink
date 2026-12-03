<?php

declare(strict_types=1);

namespace App\Theming\Manifest;

use App\Rules\GradientCss;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class SafeColor implements ValidationRule
{
    #[\Override]
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::isValid($value)) {
            $fail('The :attribute must be a single safe CSS color.');
        }
    }

    public static function isValid(mixed $value): bool
    {
        if (! is_string($value) || mb_strlen($value) > 50 || $value === '') {
            return false;
        }
        if (preg_match('/\A#[a-f0-9]{3}(?:[a-f0-9]|[a-f0-9]{3}|[a-f0-9]{5})?\z/i', $value)) {
            return true;
        }
        if (preg_match('/\A[a-z]+\z/i', $value)) {
            if (in_array(strtolower($value), ['transparent', 'currentcolor'], true)) {
                return true;
            }
            $valid = true;
            new GradientCss()->validate('color', 'linear-gradient('.$value.', '.$value.')', function () use (
                &$valid,
            ): void {
                $valid = false;
            });

            return $valid;
        }
        $number = '[+-]?(?:[0-9]+(?:\.[0-9]+)?|\.[0-9]+)';
        $channel = $number.'%?';
        $hue = $number.'(?:deg|grad|rad|turn)?';
        $alpha = $channel;
        $rgb =
            '(?:'
            .$channel
            .'\s*,\s*'
            .$channel
            .'\s*,\s*'
            .$channel
            .'(?:\s*,\s*'
            .$alpha
            .')?|'
            .$channel
            .'\s+'
            .$channel
            .'\s+'
            .$channel
            .'(?:\s*\/\s*'
            .$alpha
            .')?)';
        $hsl =
            '(?:'
            .$hue
            .'\s*,\s*'
            .$number
            .'%\s*,\s*'
            .$number
            .'%(?:\s*,\s*'
            .$alpha
            .')?|'
            .$hue
            .'\s+'
            .$number
            .'%\s+'
            .$number
            .'%(?:\s*\/\s*'
            .$alpha
            .')?)';

        return (bool) preg_match('/\A(?:rgba?\(\s*'.$rgb.'\s*\)|hsla?\(\s*'.$hsl.'\s*\))\z/i', $value);
    }
}
