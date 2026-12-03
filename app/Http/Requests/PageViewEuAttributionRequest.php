<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\PageViewEuAttributionService;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PageViewEuAttributionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $rules = [
            'token' => ['required', 'string', 'regex:/^[0-9a-zA-Z]{26}\.[0-9a-f]{64}$/'],
            'statistics_consent' => ['required', 'accepted'],
            'information_version' => ['required', 'integer', Rule::in([PageViewEuAttributionService::INFORMATION_VERSION])],
        ];
        foreach (PageViewEuAttributionService::UTM_FIELDS as $field) {
            $rules[$field] = ['sometimes', 'nullable', 'string'];
        }

        return $rules;
    }

    protected function failedValidation(ValidatorContract $validator): void
    {
        throw new HttpResponseException(response()->json([
            'data' => null,
            'message' => 'The given data was invalid.',
            'errors' => $validator->errors(),
        ], 422));
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach (array_diff(array_keys($this->all()), array_keys($this->rules())) as $field) {
                $validator->errors()->add($field, 'Unexpected field.');
            }
        }];
    }
}
