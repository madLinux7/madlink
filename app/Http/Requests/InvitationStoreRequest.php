<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\EmailAddress;

class InvitationStoreRequest extends AccountStoreRequest
{
    #[\Override]
    public function authorize(): bool
    {
        return $this->user()?->isAccountOwner() ?? false;
    }

    #[\Override]
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => EmailAddress::normalize($this->input('email'))]);
        }
    }

    #[\Override]
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['name'], $rules['password'], $rules['legal_create'], $rules['legal_edit'], $rules['legal_delete']);
        $rules['locale'] = ['required', 'in:de,en'];
        foreach (['name', 'password', 'legal_create', 'legal_edit', 'legal_delete'] as $field) {
            $rules[$field] = ['missing'];
        }

        return $rules;
    }
}
