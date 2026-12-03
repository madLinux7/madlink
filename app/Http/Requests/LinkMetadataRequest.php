<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LinkMetadataRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('writeLinks', $this->route('page')) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return ['url' => ['required', 'string', 'url:http,https', 'max:2048']];
    }
}
