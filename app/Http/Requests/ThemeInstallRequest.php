<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Theming\ThemeValidator;
use Illuminate\Foundation\Http\FormRequest;

final class ThemeInstallRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canInstallThemes() === true;
    }

    public function rules(): array
    {
        return [
            'slug' => ['required', 'string', 'max:64', 'regex:'.ThemeValidator::SLUG_PATTERN],
            'theme_version' => ['required', 'integer', 'min:1'],
            'catalog_revision' => ['required', 'string', 'regex:/\A[a-f0-9]{40}\z/'],
        ];
    }
}
