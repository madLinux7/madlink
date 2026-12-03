<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Theming\ThemeRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PageThemeResetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('writeDesign', $this->route('page')) ?? false;
    }

    public function rules(): array
    {
        return [
            'theme' => ['required', 'string', Rule::in(app(ThemeRegistry::class)->validSlugs())],
        ];
    }
}
