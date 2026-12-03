<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\QuotaMode;
use App\Enums\QuotaType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AccountLimitsUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('updateLimits', $this->route('account'));
    }

    public function rules(): array
    {
        $quotas = array_column(QuotaType::cases(), 'value');
        $rules = ['limits' => ['required', 'array:'.implode(',', $quotas), 'min:1']];
        foreach ($quotas as $quota) {
            $rules['limits.'.$quota] = ['sometimes', 'required', 'array:mode,value'];
            $rules['limits.'.$quota.'.mode'] = ['required_with:limits.'.$quota, Rule::enum(QuotaMode::class)];
            $rules['limits.'.$quota.'.value'] = [
                Rule::requiredIf(fn (): bool => $this->input('limits.'.$quota.'.mode') === 'custom'),
                Rule::prohibitedIf(fn (): bool => $this->input('limits.'.$quota.'.mode') !== 'custom'),
                'integer',
                'min:0',
                'max:'.PHP_INT_MAX,
            ];
        }

        return $rules;
    }
}
