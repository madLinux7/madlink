<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Legal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class LegalSyncRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('assignLegal', $this->route('page')) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'legal_ids' => ['present', 'array'],
            'legal_ids.*' => ['string', 'distinct', 'exists:legals,id'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $legalIds = $this->input('legal_ids', []);
                if (! is_array($legalIds) || $validator->errors()->isNotEmpty()) {
                    return;
                }

                $legals = Legal::query()
                    ->whereIn('id', $legalIds)
                    ->get(['id', 'type']);

                $hasDuplicateType = $legals
                    ->groupBy(fn (Legal $legal): string => $legal->type->value)
                    ->contains(fn ($group): bool => $group->count() > 1);

                if ($hasDuplicateType) {
                    $validator->errors()->add('legal_ids', 'Only one legal configuration per type may be assigned.');
                }
            },
        ];
    }
}
