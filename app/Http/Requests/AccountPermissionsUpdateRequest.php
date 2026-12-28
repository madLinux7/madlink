<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\AccountRole;
use App\Models\User;
use App\Rules\AccountPageGrant;
use Illuminate\Foundation\Http\FormRequest;

class AccountPermissionsUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('account')) ?? false;
    }

    protected function targetAccount(): User
    {
        return $this->route('account');
    }

    public function rules(): array
    {
        return [
            ...array_fill_keys(array_filter(array_keys($this->all()), static fn (string $key): bool => str_starts_with($key, 'infrastructure_') && $key !== 'infrastructure_edit'), ['missing']),
            ...array_fill_keys(array_filter(array_keys($this->all()), static fn (string $key): bool => str_starts_with($key, 'instance_wide_legals_')), ['missing']),
            'role' => ['missing'],
            'account_owner_id' => ['missing'],
            'account_version' => ['required', 'integer', 'min:1'],
            'infrastructure_edit' => ['missing'],
            'theme_install' => ['missing'],
            'theme_uninstall' => ['missing'],
            'themes' => $this->user()?->administersInstance() && $this->targetAccount()->role === AccountRole::Owner
                ? ['sometimes', 'array:install,uninstall']
                : ['missing'],
            'themes.install' => ['sometimes', 'required', 'boolean'],
            'themes.uninstall' => ['sometimes', 'required', 'boolean'],

            'infrastructure' => $this->user()?->administersInstance() ? ['sometimes', 'array:edit'] : ['missing'],
            'infrastructure.edit' => ['sometimes', 'required', 'boolean'],
            'instance_wide_legals' => $this->user()?->administersInstance() ? ['sometimes', 'array:edit'] : ['missing'],
            'instance_wide_legals.edit' => ['sometimes', 'required', 'boolean'],
            'legal' => ['required', 'array:create,edit,delete'],
            'legal.create' => ['required', 'boolean'],
            'legal.edit' => ['required', 'boolean'],
            'legal.delete' => ['required', 'boolean'],
            'page_access' => ['present', 'array'],
            'page_access.*.page_id' => [
                'required',
                'ulid',
                'distinct',
                new AccountPageGrant(
                    $this->targetAccount()->role === AccountRole::Employee
                        ? $this->targetAccount()->account_owner_id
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
