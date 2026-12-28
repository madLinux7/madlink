<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OwnershipTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->administersInstance() ?? false;
    }

    public function rules(): array
    {
        return [
            'owner_user_id' => [
                'required',
                'ulid',
                Rule::notIn([$this->route('page')?->owner_user_id]),
                Rule::exists('users', 'id')->whereIn('role', ['owner', 'superadmin']),
            ],
            'confirmation' => [
                $this->route('page') !== null && $this->isMethod('PUT') ? 'required' : 'sometimes',
                'string',
                'size:64',
            ],
        ];
    }
}
