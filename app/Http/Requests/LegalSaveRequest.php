<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\LegalType;
use App\Models\Legal;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class LegalSaveRequest extends FormRequest
{
    public function authorize(): bool
    {
        $legal = $this->route('legal');

        return $legal === null
            ? $this->user()?->can('create', Legal::class) ?? false
            : $this->user()?->can('update', $legal) ?? false;
    }

    public function rules(): array
    {
        $isUpdate = $this->isMethod('PUT') || $this->isMethod('PATCH');

        return [
            // Type: required on create, immutable thereafter.
            'type' => $isUpdate
                ? ['sometimes', Rule::in([$this->route('legal')?->type->value])]
                : ['required', Rule::enum(LegalType::class)],

            'name' => ['required', 'string', 'max:255'],

            ...self::imprintRules($this->disputeActive()),

            // External URL mode. Mutually exclusive with content fields; enforced in
            // withValidator via after() — keep validation declarative here.
            'external_url' => ['sometimes', 'nullable', 'string', 'url', 'max:2048'],

            // Privacy policy template config (required when type=privacy_policy & no external_url).
            'privacy_config' => ['sometimes', 'nullable', 'array:company,address,email,dsb_status,dsb_contact,additional_processing'],
            'privacy_config.dsb_status' => ['sometimes', 'in:appointed,not_appointed'],
            'privacy_config.dsb_contact' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'privacy_config.additional_processing' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'privacy_config.company' => ['sometimes', 'nullable', 'string', 'max:255'],
            'privacy_config.address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'privacy_config.email' => ['sometimes', 'nullable', 'email', 'max:255'],

            // Markdown content for TOS / Cancellation (required when type supports markdown & no external_url).
            'content_markdown' => ['sometimes', 'nullable', 'string', 'max:50000'],
        ];
    }

    public static function imprintRules(bool $requireDisputeDetails): array
    {
        return [
            'company' => ['sometimes', 'nullable', 'string', 'max:255'],
            'contact_persons' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'address' => ['sometimes', 'nullable', 'string', 'max:500', self::maxLinesRule(5)],
            'email' => ['sometimes', 'nullable', 'string', 'email', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:50'],
            'vat_id' => ['sometimes', 'nullable', 'string', 'max:50'],
            'operator_type' => ['sometimes', 'nullable', Rule::in(['natural_person', 'legal_entity'])],
            'legal_form' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'representative' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'register_type' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'register_court' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'register_number' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'supervisory_authority' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'professional_chamber' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'professional_title' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'professional_country' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'professional_rules' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'professional_rules_url' => ['sometimes', 'nullable', 'string', 'max:2000', 'url:http,https'],
            'register_required' => ['sometimes', 'nullable', 'boolean'],
            'supervision_required' => ['sometimes', 'nullable', 'boolean'],
            'regulated_profession' => ['sometimes', 'nullable', 'boolean'],

            'additional_info' => ['sometimes', 'nullable', 'string', 'max:5000'],

            'dispute_resolution_participating' => ['sometimes', 'boolean'],
            'dispute_resolution_name' => $requireDisputeDetails
                ? ['required', 'string', 'max:255']
                : ['sometimes', 'nullable', 'string', 'max:255'],
            'dispute_resolution_address' => $requireDisputeDetails
                ? ['required', 'string', 'max:500', self::maxLinesRule(5)]
                : ['sometimes', 'nullable', 'string', 'max:500', self::maxLinesRule(5)],
            'dispute_resolution_url' => $requireDisputeDetails
                ? ['required', 'string', 'url', 'max:500']
                : ['sometimes', 'nullable', 'string', 'url', 'max:500'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $hasExternalUrl = filled($this->input('external_url'));

                // Mutual exclusion: external URL cannot coexist with content fields.
                if ($hasExternalUrl) {
                    foreach (['privacy_config', 'content_markdown'] as $field) {
                        if (! filled($this->input($field))) {
                            continue;
                        }

                        $validator->errors()->add(
                            $field,
                            "The {$field} field must be empty when external_url is set.",
                        );
                    }

                    return;
                }

                $typeInput = $this->input('type');
                // On update without type in payload, fall back to existing model's type.
                $type = $typeInput
                    ? LegalType::tryFrom((string) $typeInput)
                    : $this->route('legal')->type ?? LegalType::Imprint;

                // Privacy policy: privacy_config required when not external.
                if ($type === LegalType::PrivacyPolicy && blank($this->input('privacy_config'))) {
                    $validator->errors()->add(
                        'privacy_config',
                        'The privacy_config field is required for privacy_policy type when no external_url is set.',
                    );
                }

                // Markdown types: content_markdown required when not external.
                if ($type !== null && $type->supportsMarkdown() && blank($this->input('content_markdown'))) {
                    $validator->errors()->add(
                        'content_markdown',
                        "The content_markdown field is required for {$type->value} type when no external_url is set.",
                    );
                }
            },
        ];
    }

    private function disputeActive(): bool
    {
        return filter_var($this->input('dispute_resolution_participating', false), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Custom validation closure that limits the number of newlines in a field.
     */
    private static function maxLinesRule(int $max): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($max) {
            if (\is_string($value) && substr_count($value, "\n") >= $max) {
                $fail("The {$attribute} must not exceed {$max} lines.");
            }
        };
    }
}
