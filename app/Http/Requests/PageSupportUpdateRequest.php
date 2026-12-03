<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Rules\SupportLinkValue;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PageSupportUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('writeSupport', $this->route('page')) ?? false;
    }

    public function rules(): array
    {
        return [
            'support_links' => ['sometimes', 'nullable', 'array'],
            'support_links.*' => ['array:platform,url'],
            'support_links.*.platform' => [
                'required_with:support_links',
                'string',
                Rule::in(SupportLinkValue::PLATFORMS),
            ],
            'support_links.*.url' => ['required_with:support_links', 'string', 'max:2048', new SupportLinkValue],
        ];
    }
}
