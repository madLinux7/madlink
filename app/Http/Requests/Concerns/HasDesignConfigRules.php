<?php

declare(strict_types=1);

namespace App\Http\Requests\Concerns;

use App\Theming\Manifest\DesignConfigRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator as ValidatorFactory;
use Illuminate\Validation\Validator;

/** @mixin FormRequest */
trait HasDesignConfigRules
{
    /** @return array<string, list<mixed>> */
    private function designConfigRules(string $prefix): array
    {
        $rules = DesignConfigRules::rules($prefix);
        $rules[$prefix][] = 'nullable';

        foreach ($this->designConfigDependencyRules($prefix) as $field => $fieldRules) {
            $rules[$field] = [
                'sometimes',
                ...array_filter(
                    $fieldRules,
                    static fn (mixed $rule): bool => ! (\is_string($rule) && str_starts_with($rule, 'required_if:')),
                ),
            ];
        }

        return $rules;
    }

    /**
     * Check dependencies against saved values plus the draft without adding saved
     * or computed values to the request's validated write payload.
     *
     * @param  array<string, mixed>|null  $saved  when the save changes the saved values before it applies the draft
     */
    private function validateDesignConfigDependencies(Validator $validator, string $prefix, ?array $saved = null): void
    {
        $updates = $this->input($prefix);
        if (! \is_array($updates) || $validator->errors()->has($prefix)) {
            return;
        }

        $current = Arr::only($saved ?? $this->route('page')->theme_config ?? [], DesignConfigRules::KEYS);
        $data = [];
        Arr::set($data, $prefix, array_replace_recursive($current, $updates));
        $dependencies = ValidatorFactory::make($data, $this->designConfigDependencyRules($prefix));

        foreach ($dependencies->errors()->messages() as $field => $messages) {
            if ($validator->errors()->has($field)) {
                continue;
            }

            $validator->errors()->add($field, $messages[0]);
        }
    }

    /** @return array<string, list<mixed>> */
    private function designConfigDependencyRules(string $prefix): array
    {
        return array_filter(
            DesignConfigRules::rules($prefix),
            static fn (array $rules): bool => array_any(
                $rules,
                static fn (mixed $rule): bool => \is_string($rule) && str_starts_with($rule, 'required_if:'),
            ),
        );
    }
}
