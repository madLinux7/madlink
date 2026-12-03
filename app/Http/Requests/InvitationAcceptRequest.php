<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Validation\Rules\Password;

class InvitationAcceptRequest extends InvitationTokenRequest
{
    #[\Override]
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'name' => ['required', 'string', 'max:255'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'email' => ['missing'],
            'role' => ['missing'],
            'account_owner_id' => ['missing'],
            'page_access' => ['missing'],
        ];
    }
}
