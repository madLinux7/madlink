<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Override;

/** A token keeps its lifetime. A different one means a new token. */
class ApiTokenUpdateRequest extends ApiTokenStoreRequest
{
    #[Override]
    public function rules(): array
    {
        return [...parent::rules(), 'expires_at' => ['missing']];
    }
}
