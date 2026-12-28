<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\ApiErrorCode;
use App\Enums\GlobalSetting;
use App\Exceptions\ApiValidationException;
use App\Services\MediaLimitsService;
use Closure;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class GlobalSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->administersInstance() === true;
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $keys = array_map(fn (GlobalSetting $setting): string => $setting->value, GlobalSetting::cases());
            if (array_diff(array_keys($this->all()), [...$keys, 'limits']) !== []) {
                $validator->errors()->add('settings', 'Unknown setting.');
            }
        }];
    }

    protected function failedValidation(ValidatorContract $validator): void
    {
        $details = [];
        foreach ($validator->errors()->messages() as $field => $messages) {
            $code = match ($field) {
                'limits.max_image_dimension' => ApiErrorCode::InvalidImageDimension,
                'limits.max_media_size' => \in_array(ApiErrorCode::MediaTransportLimit->value, $messages, true)
                    ? ApiErrorCode::MediaTransportLimit : ApiErrorCode::InvalidMediaSize,
                default => ApiErrorCode::InvalidSettings,
            };
            $parameters = match ($code) {
                ApiErrorCode::MediaTransportLimit => ['max_bytes' => app(MediaLimitsService::class)->transportMaximum()],
                ApiErrorCode::InvalidImageDimension => ['min' => 200, 'max' => 16383],
                default => [],
            };
            $details[$field] = ['code' => $code->value, 'params' => $parameters];
        }
        throw new ApiValidationException($details);
    }

    public function rules(MediaLimitsService $limits): array
    {
        if ($this->isMethod('GET')) {
            return [];
        }
        $rules = [
            'limits' => ['sometimes', 'required', 'array:max_image_dimension,max_media_size', 'min:1'],
            'limits.max_image_dimension' => ['sometimes', 'required', 'integer:strict', 'between:200,16383'],
            'limits.max_media_size' => [
                'sometimes', 'required', 'integer:strict', 'min:1',
                function (string $attribute, mixed $value, Closure $fail) use ($limits): void {
                    if (\is_int($value) && $value > $limits->transportMaximum()) {
                        $fail(ApiErrorCode::MediaTransportLimit->value);
                    }
                },
            ],
        ];
        $hasFeatures = $this->hasAny(array_map(fn (GlobalSetting $setting): string => $setting->value, GlobalSetting::cases()));
        foreach (GlobalSetting::cases() as $setting) {
            $rules[$setting->value] = [
                $hasFeatures || ! $this->has('limits') ? 'required' : 'sometimes',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! \is_bool($value)) {
                        $fail('The value must be a boolean.');
                    }
                },
            ];
        }

        return $rules;
    }
}
