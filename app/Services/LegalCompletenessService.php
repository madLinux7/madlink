<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\InfrastructureCategory;
use App\Enums\InfrastructureStatus;
use App\Enums\LegalType;
use App\Models\Legal;
use App\Models\Page;

class LegalCompletenessService
{
    /** @return array{enabled: bool, complete: bool, warnings: list<array{code: string, params: array<string, string>}>} */
    public function forLegal(Legal $legal, ?LegalInfrastructureSnapshot $infrastructure = null): array
    {
        $infrastructure ??= app(LegalInfrastructureState::class)->forRequest(request());
        if (! $infrastructure->enabled) {
            return ['enabled' => false, 'complete' => false, 'warnings' => []];
        }
        $warnings = [];
        if ($legal->is_external) {
            return ['enabled' => true, 'complete' => true, 'warnings' => []];
        }
        if ($legal->type === LegalType::Imprint) {
            $required = ['company', 'address', 'email'];
            if ($legal->operator_type === null) {
                $warnings[] = $this->warning('applicability_unknown', ['field' => 'operator_type']);
            } elseif ($legal->operator_type === 'legal_entity') {
                $required = [...$required, 'legal_form', 'representative'];
            }
            foreach ([
                'register_required' => ['register_type', 'register_court', 'register_number'],
                'supervision_required' => ['supervisory_authority'],
                'regulated_profession' => ['professional_chamber', 'professional_title', 'professional_country', 'professional_rules', 'professional_rules_url'],
            ] as $flag => $fields) {
                if ($legal->{$flag} === null) {
                    $warnings[] = $this->warning('applicability_unknown', ['field' => $flag]);
                } elseif ($legal->{$flag}) {
                    $required = [...$required, ...$fields];
                }
            }
            foreach ($required as $field) {
                if (blank($legal->{$field})) {
                    $warnings[] = $this->warning('missing_field', ['field' => $field]);
                }
            }
        } elseif ($legal->type === LegalType::PrivacyPolicy) {
            $config = $legal->privacy_config ?? [];
            foreach (['company', 'address', 'email'] as $field) {
                if (blank($config[$field] ?? $legal->{$field})) {
                    $warnings[] = $this->warning('missing_field', ['field' => $field]);
                }
            }
            if (($config['dsb_status'] ?? null) === 'appointed' && blank($config['dsb_contact'] ?? null)) {
                $warnings[] = $this->warning('missing_field', ['field' => 'dsb_contact']);
            }
            foreach ($this->incompleteServices($infrastructure->categories) as $service) {
                $warnings[] = $this->warning('service_incomplete', $service);
            }
        }

        return ['enabled' => true, 'complete' => $warnings === [], 'warnings' => $warnings];
    }

    /**
     * A service only counts as incomplete when every detail besides its provider name is empty and its third-country status is unknown.
     *
     * @param  array<string, mixed>  $config
     * @return list<array{provider: string, category: string}>
     */
    private function incompleteServices(array $config): array
    {
        $services = [];
        foreach (InfrastructureCategory::cases() as $category) {
            $value = $config[$category->value] ?? [];
            if (($value['status'] ?? null) !== InfrastructureStatus::Configured->value) {
                continue;
            }
            foreach ($value['services'] ?? [] as $service) {
                $details = array_diff_key($service, ['provider' => true, 'third_country_status' => true]);
                $transferKnown = \in_array($service['third_country_status'] ?? null, ['yes', 'no'], true);
                if (! $transferKnown && array_filter($details, filled(...)) === []) {
                    $services[] = ['provider' => (string) ($service['provider'] ?? ''), 'category' => $category->value];
                }
            }
        }

        return $services;
    }

    /** @return list<array{code: string, params: array<string, string>}> */
    public function forPage(Page $page, ?LegalInfrastructureSnapshot $infrastructure = null): array
    {
        $infrastructure ??= app(LegalInfrastructureState::class)->forRequest(request());
        if (! $infrastructure->enabled) {
            return [];
        }
        $legals = $page->loadMissing('legals')->legals->keyBy(fn (Legal $legal): string => $legal->type->value);
        $warnings = [];
        foreach ([LegalType::Imprint, LegalType::PrivacyPolicy] as $type) {
            $legal = $legals->get($type->value);
            if ($legal === null) {
                $warnings[] = $this->warning($type === LegalType::Imprint ? 'missing_imprint' : 'missing_privacy');
            } else {
                $warnings = [...$warnings, ...$this->forLegal($legal, $infrastructure)['warnings']];
            }
        }

        return $warnings;
    }

    /**
     * @param  array<string, string>  $params
     * @return array{code: string, params: array<string, string>}
     */
    private function warning(string $code, array $params = []): array
    {
        return ['code' => $code, 'params' => $params];
    }
}
