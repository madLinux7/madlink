<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MediaReservationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('writeMedia', $this->route('page')) ?? false;
    }

    public function rules(): array
    {
        return [
            'media_id' => [
                'required',
                'ulid',
                Rule::exists('media', 'id')->where('account_owner_id', $this->route('page')?->owner_user_id),
            ],
            'kind' => ['required', Rule::in(['profile-image', 'og-image', 'background', 'link-thumbnail'])],
        ];
    }
}
