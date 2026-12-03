<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TemporaryFaviconRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('writeLinks', $this->route('page')) ?? false;
    }

    public function rules(): array
    {
        return ['url' => ['required', 'url:http,https', 'max:2048']];
    }
}
