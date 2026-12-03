<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LinkReorderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('writeLinks', $this->route('page')) ?? false;
    }

    public function rules(): array
    {
        return [
            'links' => ['required', 'array', 'min:1'],
            'links.*.id' => ['required', 'string', 'exists:links,id'],
            'links.*.sort_order' => ['required', 'integer', 'min:0'],
        ];
    }
}
