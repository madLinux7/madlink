<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\User;
use App\Rules\AccountPageGrant;
use App\Services\EmailAddress;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Override;

class AccountStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', User::class) ?? false;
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
        return [
            ...array_fill_keys(array_filter(array_keys($this->all()), static fn (string $key): bool => str_starts_with($key, 'infrastructure_') && $key !== 'infrastructure_edit'), ['missing']),
            'infrastructure' => ['missing'],
            ...array_fill_keys(array_filter(array_keys($this->all()), static fn (string $key): bool => str_starts_with($key, 'instance_wide_legals_')), ['missing']),
            'instance_wide_legals' => ['missing'],
            'themes' => ['missing'],
            'infrastructure_edit' => ['missing'],
            'theme_install' => ['missing'],
            'theme_uninstall' => ['missing'],
            'role' => ['required', Rule::in(['owner', 'employee'])],
            'account_owner_id' => [
                'required_if:role,employee',
                Rule::prohibitedIf($this->input('role') !== 'employee'),
                'ulid',
                Rule::exists('users', 'id')->whereIn('role', ['owner', 'superadmin']),
            ],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'legal_create' => ['sometimes', 'boolean'],
            'legal_edit' => ['sometimes', 'boolean'],
            'legal_delete' => ['sometimes', 'boolean'],
            'page_access' => ['sometimes', 'array'],
            'page_access.*.page_id' => [
                'required',
                'ulid',
                'distinct',
                new AccountPageGrant(
                    $this->input('role') === 'employee' && \is_string($this->input('account_owner_id'))
                        ? $this->input('account_owner_id')
                        : null,
                ),
            ],
            'page_access.*.profile' => ['required', 'in:none,read,write'],
            'page_access.*.design' => ['required', 'in:none,read,write'],
            'page_access.*.links' => ['required', 'in:none,read,write'],
            'page_access.*.support' => ['required', 'in:none,read,write'],
            'page_access.*' => ['array:page_id,profile,design,links,support,analytics,media,can_change_slug'],
            'page_access.*.media' => ['sometimes', 'in:none,read,write'],
            'page_access.*.analytics' => ['required', 'in:none,read'],
            'page_access.*.can_change_slug' => ['required', 'boolean'],
        ];
    }
}
