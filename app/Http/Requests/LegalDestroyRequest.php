<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LegalDestroyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('delete', $this->route('legal')) ?? false;
    }

    public function rules(): array
    {
        return [
            'force' => ['sometimes', 'boolean'],
            'affected_page_ids' => ['sometimes', 'array'],
            'affected_page_ids.*' => ['ulid', 'distinct'],
        ];
    }
}
