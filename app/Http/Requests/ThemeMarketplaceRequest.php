<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Theming\Presentation\PresentationMetadata;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

final class ThemeMarketplaceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'q' => ['sometimes', 'nullable', 'string', 'max:160'],
            'tag' => [
                'sometimes',
                'nullable',
                'string',
                'max:96',
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if (
                        is_string($value)
                        && preg_match('/\A[\p{L}\p{M}\p{Nd}]+(?:-[\p{L}\p{M}\p{Nd}]+)*\z/u', $value) !== 1
                    ) {
                        $fail('The tag must be a tag identifier.');
                    } elseif (
                        is_string($value)
                        && (
                            grapheme_strlen(PresentationMetadata::normalize($value)) < 2
                            || grapheme_strlen(PresentationMetadata::normalize($value)) > 24
                        )
                    ) {
                        $fail('The tag must contain 2–24 characters.');
                    }
                },
            ],
            'catalog_origin' => ['sometimes', 'nullable', 'in:official,community'],
            'locale' => ['sometimes', 'in:de,en'],
        ];
    }
}
