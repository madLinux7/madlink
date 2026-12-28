<?php

declare(strict_types=1);

namespace App\Theming\Manifest;

use App\Enums\GradientPreset;
use App\Rules\GradientCss;
use App\Services\FontService;
use App\Theming\ThemeValidator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use stdClass;

final class DesignConfigRules
{
    public const array KEYS = [
        'background',
        'gradient',
        'custom_gradient',
        'font',
        'avatar',
        'link_button',
        'qr_code',
        'accent_color',
        'accent_color_active',
    ];

    public const array BACKGROUNDS = ['gradient', 'profile_pic', 'custom'];

    public const array LINK_BUTTON_FORMS = ['rect', 'rounded'];

    public const array LINK_BUTTON_TYPES = ['filled', 'outlined'];

    public const array SHADOW_TYPES = ['drop_right', 'drop_left', 'none', 'plain', 'inset', 'lgbtq', 'glossy'];

    public const array QR_CODES = ['toggle', 'always', 'hide'];

    /** @return array<string, list<mixed>> */
    public static function rules(string $prefix, bool $requireAvatarDefaults = false): array
    {
        $rules = [
            $prefix => ['sometimes', 'array:'.implode(',', self::KEYS)],
            $prefix.'.background' => ['sometimes', 'string', Rule::in(self::BACKGROUNDS)],
            $prefix.'.gradient' => [
                'sometimes',
                'string',
                Rule::in([...array_column(GradientPreset::cases(), 'value'), 'custom']),
            ],
            $prefix.'.custom_gradient' => [
                'required_if:'.$prefix.'.gradient,custom',
                'nullable',
                'string',
                'max:1000',
                new GradientCss,
            ],
            $prefix.'.font' => ['sometimes', 'array:custom,head,body'],
            $prefix.'.font.custom' => ['sometimes', 'boolean:strict'],

            $prefix.'.link_button' => [
                'sometimes',
                'array:shadow_custom,gap_x_custom,gap_y_custom,gap_x,gap_y,form,shadow_type,type,color_custom,default_color,text_color_custom,default_text_color,shadow_color_custom,shadow_color',
            ],
            $prefix.'.link_button.gap_x' => ['sometimes', 'integer:strict', 'between:0,228'],
            $prefix.'.link_button.gap_y' => ['sometimes', 'integer:strict', 'between:8,72'],
            $prefix.'.link_button.form' => ['sometimes', 'string', Rule::in(self::LINK_BUTTON_FORMS)],
            $prefix.'.link_button.shadow_type' => [
                'sometimes',
                'string',
                Rule::in(self::SHADOW_TYPES),
            ],
            $prefix.'.link_button.type' => ['sometimes', 'string', Rule::in(self::LINK_BUTTON_TYPES)],
            $prefix.'.qr_code' => ['sometimes', 'string', Rule::in(self::QR_CODES)],
            $prefix.'.accent_color' => [
                'required_if:'.$prefix.'.accent_color_active,true',
                'nullable',
                'string',
                'regex:/\A#[0-9a-fA-F]{6}\z/',
            ],
            $prefix.'.accent_color_active' => ['sometimes', 'boolean:strict'],
        ];
        foreach (['head', 'body'] as $channel) {
            $rules[$prefix.'.font.'.$channel] = ['sometimes', 'array:family,weight'];
            $rules[$prefix.'.font.'.$channel.'.family'] = ['sometimes', 'string', Rule::in(FontService::keys())];
            $rules[$prefix.'.font.'.$channel.'.weight'] = [
                'sometimes',
                'integer:strict',
                'between:100,900',
                'multiple_of:100',
            ];
        }
        foreach ([
            'shadow_custom',
            'gap_x_custom',
            'gap_y_custom',
            'color_custom',
            'text_color_custom',
            'shadow_color_custom',
        ] as $key) {
            $rules[$prefix.'.link_button.'.$key] = ['sometimes', 'boolean:strict'];
        }
        foreach (['default_color', 'default_text_color', 'shadow_color'] as $key) {
            $rules[$prefix.'.link_button.'.$key] = ['sometimes', 'nullable', 'string', 'max:50', new SafeColor];
        }

        return [
            ...array_map(static fn (array $rules): array => ['bail', new NonBlankValue, ...$rules], $rules),
            ...self::avatarRules($prefix.'.avatar', $requireAvatarDefaults),
        ];
    }

    /** @return array<string, list<mixed>> */
    public static function avatarRules(string $prefix, bool $required = false): array
    {
        return array_map(static fn (array $rules): array => ['bail', new NonBlankValue, ...$rules], [
            $prefix => [$required ? 'required' : 'sometimes', 'array:custom,border-radius,breakpoints'],
            $prefix.'.custom' => ['sometimes', 'boolean:strict'],
            $prefix.'.border-radius' => [
                $required ? 'required' : 'sometimes',
                'string',
                'regex:'.ThemeValidator::AVATAR_BORDER_RADIUS_PATTERN,
            ],
            $prefix.'.breakpoints' => [$required ? 'present' : 'sometimes', 'array', 'list', 'max:10'],
            $prefix.'.breakpoints.*' => [
                'required',
                'array:x,max-width,max-height',
                'required_array_keys:x,max-width,max-height',
            ],
            $prefix.'.breakpoints.*.x' => ['required', 'integer:strict', 'between:1,7680', 'distinct:strict'],
            $prefix.'.breakpoints.*.max-width' => ['required', 'integer:strict', 'between:1,4096'],
            $prefix.'.breakpoints.*.max-height' => ['required', 'integer:strict', 'between:1,4096'],
        ]);
    }

    /**
     * Manifests state standard values only by supplying them, so every switch is rejected.
     *
     * @return array<string, list<mixed>>
     */
    public static function manifestRules(string $prefix, bool $requireAvatarDefaults = false): array
    {
        $rules = self::withoutGroupSwitches($prefix, $requireAvatarDefaults);
        unset($rules[$prefix.'.accent_color_active']);
        foreach ([$prefix, $prefix.'.accent_color'] as $field) {
            $rules[$field] = array_values(array_filter(
                array_map(static fn (mixed $rule): mixed => \is_string($rule) && str_starts_with($rule, 'array:')
                    ? 'array:'.implode(',', array_diff(explode(',', substr($rule, 6)), ['accent_color_active']))
                    : $rule, $rules[$field]),
                static fn (mixed $rule): bool => ! (\is_string($rule) && str_starts_with($rule, 'required_if:')),
            ));
        }

        return $rules;
    }

    /** @return array<string, list<mixed>> */
    private static function withoutGroupSwitches(string $prefix, bool $requireAvatarDefaults = false): array
    {
        $rules = self::rules($prefix, $requireAvatarDefaults);
        foreach ([
            'font' => ['custom'],
            'avatar' => ['custom'],
            'link_button' => [
                'gap_x_custom',
                'gap_y_custom',
                'shadow_custom',
                'color_custom',
                'text_color_custom',
                'shadow_color_custom',
            ],
        ] as $group => $flags) {
            foreach ($flags as $flag) {
                unset($rules[$prefix.'.'.$group.'.'.$flag]);
            }
            foreach ($rules[$prefix.'.'.$group] as &$rule) {
                if (! (\is_string($rule) && str_starts_with($rule, 'array:'))) {
                    continue;
                }

                $rule = 'array:'.implode(',', array_diff(explode(',', substr($rule, 6)), $flags));
            }
            unset($rule);
        }

        return $rules;
    }

    /** @return array<string, list<mixed>> */
    public static function resolvedRules(string $prefix): array
    {
        $rules = self::withoutGroupSwitches($prefix);
        foreach ($rules as $field => &$constraints) {
            if (str_contains($field, '*')) {
                continue;
            }

            $constraints = array_map(static fn (mixed $rule): mixed => $rule === 'sometimes'
                ? 'present'
                : $rule, $constraints);
        }
        unset($constraints);

        return $rules;
    }

    /** @param array<string, mixed> $config */
    public static function toObject(array $config): stdClass
    {
        foreach (['font', 'avatar', 'link_button'] as $key) {
            if (! (isset($config[$key]) && \is_array($config[$key]))) {
                continue;
            }

            $config[$key] = (object) $config[$key];
        }
        if (isset($config['font'])) {
            foreach (['head', 'body'] as $channel) {
                if (! isset($config['font']->{$channel})) {
                    continue;
                }

                $config['font']->{$channel} = (object) $config['font']->{$channel};
            }
        }

        return (object) $config;
    }

    /** @return list<string> */
    public static function manifestFaults(mixed $config, bool $requireAvatarDefaults): array
    {
        if (! $config instanceof stdClass) {
            return ['default_config must be a TOML table'];
        }
        $faults = [];
        foreach (['font', 'avatar', 'link_button'] as $key) {
            if (! (property_exists($config, $key) && ! $config->{$key} instanceof stdClass)) {
                continue;
            }

            $faults[] = 'default_config.'.$key.' must be a TOML table';
        }
        if (($config->font ?? null) instanceof stdClass) {
            foreach (['head', 'body'] as $channel) {
                if (! (property_exists($config->font, $channel) && ! $config->font->{$channel} instanceof stdClass)) {
                    continue;
                }

                $faults[] = 'default_config.font.'.$channel.' must be a TOML table';
            }
        }
        if (($config->avatar ?? null) instanceof stdClass && property_exists($config->avatar, 'breakpoints')) {
            if (! \is_array($config->avatar->breakpoints)) {
                $faults[] = 'default_config.avatar.breakpoints must be a TOML array';
            } else {
                foreach ($config->avatar->breakpoints as $index => $breakpoint) {
                    if ($breakpoint instanceof stdClass) {
                        continue;
                    }

                    $faults[] = 'default_config.avatar.breakpoints.'.$index.' must be a TOML table';
                }
            }
        }
        $validator = Validator::make(
            ['default_config' => TomlManifest::toArray($config)],
            self::manifestRules('default_config', $requireAvatarDefaults),
        );
        foreach ($validator->errors()->messages() as $field => $messages) {
            foreach ($messages as $message) {
                $faults[] = $field.': '.$message;
            }
        }

        return $faults;
    }
}
