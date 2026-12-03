<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LegalInfrastructureReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('legal')) ?? false;
    }

    public function rules(): array
    {
        return ['revision' => ['required', 'integer', 'min:0']];
    }
}
