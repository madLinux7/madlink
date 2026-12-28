<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\User;
use App\Services\EmailAddress;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Override;

class AccountUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        abort_if(
            $this->user()?->apiToken() !== null && $this->hasAny(['email', 'password']),
            403,
            'API tokens cannot change email addresses or passwords.',
        );

        return $this->user()?->can('update', $this->route('account')) ?? false;
    }

    #[Override]
    protected function prepareForValidation(): void
    {
        if (\is_string($this->input('email'))) {
            $this->merge(['email' => EmailAddress::normalize($this->input('email'))]);
        }
    }

    public function rules(): array
    {
        /** @var User $account */
        $account = $this->route('account');

        return [
            ...array_fill_keys(array_filter(array_keys($this->all()), static fn (string $key): bool => str_starts_with($key, 'infrastructure_') && $key !== 'infrastructure_edit'), ['missing']),
            'infrastructure' => ['missing'],
            ...array_fill_keys(array_filter(array_keys($this->all()), static fn (string $key): bool => str_starts_with($key, 'instance_wide_legals_')), ['missing']),
            'instance_wide_legals' => ['missing'],
            'themes' => ['missing'],
            'infrastructure_edit' => ['missing'],
            'theme_install' => ['missing'],
            'theme_uninstall' => ['missing'],
            'role' => ['missing'],
            'account_owner_id' => ['missing'],

            'account_version' => ['sometimes', 'integer', 'min:1'],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => [
                'sometimes',
                'required',
                'email',
                'max:255',
                Rule::unique('users')->ignore($account->id),
            ],
            'password' => ['sometimes', 'required', 'confirmed', Password::min(8)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
