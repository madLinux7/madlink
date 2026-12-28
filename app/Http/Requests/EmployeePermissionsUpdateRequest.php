<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\User;
use Override;

class EmployeePermissionsUpdateRequest extends AccountPermissionsUpdateRequest
{
    #[Override]
    public function authorize(): bool
    {
        return $this->user()?->can('manageEmployee', $this->route('employee')) ?? false;
    }

    #[Override]
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['legal'], $rules['legal.create'], $rules['legal.edit'], $rules['legal.delete']);
        $rules['account_version'] = ['sometimes', 'integer', 'min:1'];
        $rules['legal'] = ['missing'];
        $rules['infrastructure'] = ['missing'];
        $rules['instance_wide_legals'] = ['missing'];
        unset($rules['instance_wide_legals.edit']);
        $rules['is_active'] = ['sometimes', 'required', 'boolean'];

        return $rules;
    }

    #[Override]
    protected function targetAccount(): User
    {
        return $this->route('employee');
    }
}
