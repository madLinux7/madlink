<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\PageViewEuAttributionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class LinkClickRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'statistics_consent' => ['sometimes', 'boolean'],
            'information_version' => ['sometimes', 'integer'],
            ...array_fill_keys(PageViewEuAttributionService::UTM_FIELDS, ['sometimes', 'nullable', 'string']),
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'data' => null, 'message' => 'Invalid click data.', 'errors' => $validator->errors(),
        ], 422));
    }
}
