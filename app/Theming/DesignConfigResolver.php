<?php

declare(strict_types=1);

namespace App\Theming;

use App\Theming\Manifest\DesignConfigRules;
use App\Theming\Rendering\ResolvedDesignConfig;
use Illuminate\Contracts\Validation\Factory;
use Illuminate\Support\Arr;

/** Resolves display values without changing the stored custom configuration. */
final readonly class DesignConfigResolver
{
    public function __construct(
        private Factory $validator,
    ) {}

    /**
     * @param  array<string, mixed>  $saved
     */
    public function resolve(array $saved, ?Theme $theme): ResolvedDesignConfig
    {
        // Switched-off values are theme-independent; only the avatar follows the theme.
        $defaults = DesignConfigDefaults::core();
        if ($theme !== null) {
            $defaults['avatar'] = DesignConfigDefaults::forTheme($theme)['avatar'];
        }
        $resolved = DesignConfigDefaults::complete($saved, $defaults);
        foreach (['font', 'avatar'] as $group) {
            if (($saved[$group]['custom'] ?? false) === true) {
                continue;
            }

            $resolved[$group] = $defaults[$group];
        }
        foreach ([
            'gap_x' => 'gap_x_custom',
            'gap_y' => 'gap_y_custom',
            'shadow_type' => 'shadow_custom',
            'default_color' => 'color_custom',
            'default_text_color' => 'text_color_custom',
            'shadow_color' => 'shadow_color_custom',
        ] as $key => $flag) {
            if (($saved['link_button'][$flag] ?? false) === true) {
                continue;
            }

            $resolved['link_button'][$key] = $defaults['link_button'][$key];
        }
        foreach (['font', 'avatar'] as $group) {
            unset($resolved[$group]['custom']);
        }
        foreach ([
            'gap_x_custom',
            'gap_y_custom',
            'shadow_custom',
            'color_custom',
            'text_color_custom',
            'shadow_color_custom',
        ] as $flag) {
            unset($resolved['link_button'][$flag]);
        }
        $validation = $this->validator->make(['design' => $resolved], DesignConfigRules::resolvedRules('design'));
        foreach (array_keys($validation->errors()->messages()) as $field) {
            $key = substr($field, \strlen('design.'));
            if (str_starts_with($key, 'avatar.breakpoints')) {
                $key = 'avatar.breakpoints';
            }
            Arr::set($resolved, $key, Arr::get($defaults, $key));
        }

        return new ResolvedDesignConfig($resolved);
    }
}
