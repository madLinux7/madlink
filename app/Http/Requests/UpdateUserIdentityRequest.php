<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\EmailAddress;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Override;

class UpdateUserIdentityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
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
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users')->ignore($this->user()?->id),
            ],
        ];
    }
}
