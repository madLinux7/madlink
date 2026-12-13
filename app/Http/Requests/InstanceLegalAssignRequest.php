<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Legal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InstanceLegalAssignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('assignInstanceWide', Legal::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'legal_id' => ['present', 'nullable', 'string', Rule::exists('legals', 'id')->where('type', $this->route('type'))],
        ];
    }
}
