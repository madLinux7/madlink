<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\AccountMediaService;
use Illuminate\Foundation\Http\FormRequest;

class AccountMediaDeleteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return app(AccountMediaService::class)->canWriteUnused($this->user());
    }

    public function rules(): array
    {
        return [
            'ids' => ['present', 'array', $this->isMethod('DELETE') ? 'min:0' : 'min:1'],
            'ids.*' => ['required', 'ulid', 'distinct'],
            'confirmation' => [$this->isMethod('DELETE') ? 'required' : 'prohibited', 'string', 'size:64'],
        ];
    }
}
