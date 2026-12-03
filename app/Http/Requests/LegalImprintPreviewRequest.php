<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Legal;
use Illuminate\Foundation\Http\FormRequest;

class LegalImprintPreviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Legal::class) ?? false;
    }

    public function rules(): array
    {
        return [
            ...LegalSaveRequest::imprintRules(requireDisputeDetails: false),
            'dispute_resolution_url' => ['sometimes', 'nullable', 'string', 'url:http,https,mailto', 'max:500'],
            'lang' => ['sometimes', 'string', 'in:de,en'],
        ];
    }
}
