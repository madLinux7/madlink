<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PageMediaIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('readMedia', $this->route('page')) ?? false;
    }

    public function rules(): array
    {
        return [
            'kind' => ['sometimes', Rule::in(['profile-image', 'og-image', 'background', 'link-thumbnail'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
