<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\User;
use App\Services\EmailAddress;
use Override;

class InvitationStoreRequest extends AccountStoreRequest
{
    #[Override]
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && ($user->administersInstance() || $user->can('manageEmployees', User::class));
    }

    #[Override]
    protected function prepareForValidation(): void
    {
        if (\is_string($this->input('email'))) {
            $this->merge(['email' => EmailAddress::normalize($this->input('email'))]);
        }
    }

    #[Override]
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
