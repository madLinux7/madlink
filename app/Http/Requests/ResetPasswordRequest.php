<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\EmailAddress;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class ResetPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    #[\Override]
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => EmailAddress::normalize($this->input('email'))]);
        }
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'email', 'max:254'],
            'token' => ['required', 'string', 'max:256'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ];
    }
}
