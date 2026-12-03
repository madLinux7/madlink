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
            $rules[$prefix.'.services.*'] = ['array:provider,address,countries,purpose,data_categories,recipient_role,retention,third_country_status,target_country,transfer_mechanism,evidence_notes'];
            foreach (['provider', 'address', 'purpose', 'recipient_role', 'retention', 'target_country', 'transfer_mechanism', 'evidence_notes'] as $field) {
                $rules[$prefix.'.services.*.'.$field] = ['present', 'nullable', 'string', 'max:5000'];
            }
            foreach (['countries', 'data_categories'] as $field) {
                $rules[$prefix.'.services.*.'.$field] = ['present', 'nullable', 'array', 'max:50'];
                $rules[$prefix.'.services.*.'.$field.'.*'] = ['string', 'max:255'];
            }
            $rules[$prefix.'.services.*.third_country_status'] = ['present', 'nullable', Rule::in(['unknown', 'yes', 'no'])];
            $rules[$prefix.'.services'][] = Rule::when($this->input($prefix.'.status') === InfrastructureStatus::Configured->value, 'min:1');
        }

        return $rules;
    }
}
