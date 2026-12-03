<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ThemePresentationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'source' => ['required', 'in:installed,catalog'],
            'theme_version' => ['required_if:source,catalog', 'prohibited_if:source,installed', 'integer', 'min:1'],
            'locale' => ['required', 'in:de,en'],
        ];
    }
}
