<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\MediaCategory;
use App\Services\AccountMediaService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AccountMediaIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return app(AccountMediaService::class)->canRead($this->user());
    }

    public function rules(): array
    {
        return [
            'category' => ['sometimes', Rule::in(['all', ...array_column(MediaCategory::cases(), 'value')])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
