<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class EmployeeUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageEmployee', $this->route('employee')) ?? false;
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
            'is_active' => ['required', 'boolean'],
            'name' => ['missing'],
            'email' => ['missing'],
            'password' => ['missing'],
            'role' => ['missing'],
            'account_owner_id' => ['missing'],
            'legal' => ['missing'],
            'legal_create' => ['missing'],
            'legal_edit' => ['missing'],
            'legal_delete' => ['missing'],
        ];
    }
}
