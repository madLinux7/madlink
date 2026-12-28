<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\InfrastructureCategory;
use App\Enums\InfrastructureStatus;
use App\Models\LegalInfrastructure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LegalInfrastructureWriteRequest extends FormRequest
{
    public const array TEXT_FIELDS = ['provider', 'address', 'purpose', 'recipient_role', 'retention', 'target_country', 'transfer_mechanism', 'evidence_notes'];

    public const array LIST_FIELDS = ['countries', 'data_categories'];

    public const array THIRD_COUNTRY_STATUSES = ['unknown', 'yes', 'no'];

    public function authorize(): bool
    {
        return $this->user()?->can('update', LegalInfrastructure::class) ?? false;
    }

    public function rules(): array
    {
        $rules = ['revision' => ['required', 'integer', 'min:0']];
        $categories = array_column(InfrastructureCategory::cases(), 'value');
        $rules += ['categories' => ['required', 'array:'.implode(',', $categories)]];
        foreach ($categories as $category) {
            $prefix = 'categories.'.$category;
            $rules[$prefix] = ['required', 'array:status,services'];
            $rules[$prefix.'.status'] = ['required', Rule::in(array_column(InfrastructureStatus::cases(), 'value'))];
            $rules[$prefix.'.services'] = ['present', 'array', 'max:50'];
            $rules[$prefix.'.services.*'] = ['array:'.implode(',', [...self::TEXT_FIELDS, ...self::LIST_FIELDS, 'third_country_status'])];
            foreach (self::TEXT_FIELDS as $field) {
                $rules[$prefix.'.services.*.'.$field] = ['present', 'nullable', 'string', 'max:5000'];
            }
            foreach (self::LIST_FIELDS as $field) {
                $rules[$prefix.'.services.*.'.$field] = ['present', 'nullable', 'array', 'max:50'];
                $rules[$prefix.'.services.*.'.$field.'.*'] = ['string', 'max:255'];
            }
            $rules[$prefix.'.services.*.third_country_status'] = ['present', 'nullable', Rule::in(self::THIRD_COUNTRY_STATUSES)];
            $rules[$prefix.'.services'][] = Rule::when($this->input($prefix.'.status') === InfrastructureStatus::Configured->value, 'min:1');
        }

        return $rules;
    }
}
