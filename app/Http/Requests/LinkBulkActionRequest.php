<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\LinkBulkAction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LinkBulkActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('writeLinks', $this->route('page')) ?? false;
    }

    public function rules(): array
    {
        return [
            'action' => ['required', Rule::enum(LinkBulkAction::class)],
            'link_ids' => ['required', 'array', 'min:1'],
            'link_ids.*' => ['required', 'string', 'ulid', 'distinct'],
        ];
    }
}
