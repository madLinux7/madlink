<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PasskeyRenameRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->id === $this->route('passkey')?->user_id;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
        ];
    }
}
