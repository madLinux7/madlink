<?php

declare(strict_types=1);

namespace App\Theming;

/** Core off values and the theme standard values applied by an explicit reset. */
final class DesignConfigDefaults
{
    /** @return array<string, mixed> */
    public static function core(): array
    {
        return [
            'background' => 'gradient',
            'gradient' => 'brand-default',
            'custom_gradient' => null,
            'font' => [
                'custom' => false,
                'head' => ['family' => 'geist', 'weight' => 700],
                'body' => ['family' => 'geist', 'weight' => 500],
            ],
            'avatar' => [
                'custom' => false,
                'border-radius' => '50%',
                'breakpoints' => [],
            ],
            'link_button' => [
                'gap_x_custom' => false,
                'gap_y_custom' => false,
                'shadow_custom' => false,
                'gap_x' => 0,
                'gap_y' => 14,
                'form' => 'rounded',
                'shadow_type' => 'none',
                'type' => 'filled',
                'color_custom' => false,
                'default_color' => null,
                'text_color_custom' => false,
                'default_text_color' => null,
                'shadow_color_custom' => false,
                'shadow_color' => null,
            ],
            'qr_code' => 'toggle',
            'accent_color' => null,
            'accent_color_active' => false,
        ];
    }

    /**
     * Complete validated author defaults for an explicit reset, never a refresh.
     *
     * @return array<string, mixed>
     */
    public static function forTheme(Theme $theme): array
    {
        return self::complete($theme->defaultConfig ?? [], self::core());
    }

    private const array LINK_BUTTON_SWITCHES = [
        'gap_x' => 'gap_x_custom',
        'gap_y' => 'gap_y_custom',
        'shadow_type' => 'shadow_custom',
        'default_color' => 'color_custom',
        'default_text_color' => 'text_color_custom',
        'shadow_color' => 'shadow_color_custom',
    ];

    /**
     * The theme's standard values as a patch: a switch is on with the value for everything the
     * manifest supplies and off without a value otherwise, so merging keeps saved custom values.
     *
     * @return array<string, mixed>
     */
    public static function standard(Theme $theme): array
    {
        $manifest = $theme->defaultConfig ?? [];
        $core = self::core();
        $patch = [];
        foreach (['background', 'gradient', 'custom_gradient', 'qr_code'] as $key) {
            $patch[$key] = \array_key_exists($key, $manifest) ? $manifest[$key] : $core[$key];
        }
        $patch['accent_color_active'] = \array_key_exists('accent_color', $manifest);
        if ($patch['accent_color_active']) {
            $patch['accent_color'] = $manifest['accent_color'];
        }

        $font = $manifest['font'] ?? [];
        $patch['font'] = \array_key_exists('head', $font) || \array_key_exists('body', $font)
            ? [...self::complete($font, $core['font']), 'custom' => true]
            : ['custom' => false];
        $patch['avatar'] = [...self::forTheme($theme)['avatar'], 'custom' => true];

        $button = $manifest['link_button'] ?? [];
        $patch['link_button'] = [
            'form' => $button['form'] ?? $core['link_button']['form'],
            'type' => $button['type'] ?? $core['link_button']['type'],
        ];
        foreach (self::LINK_BUTTON_SWITCHES as $field => $flag) {
            $patch['link_button'][$flag] = \array_key_exists($field, $button);
            if ($patch['link_button'][$flag]) {
                $patch['link_button'][$field] = $button[$field];
            }
        }

        return $patch;
    }

    /**
     * Merge a design patch over a saved config; avatar breakpoints are a list and replace whole.
     *
     * @param  array<string, mixed>  $saved
     * @param  array<string, mixed>  $patch
     * @return array<string, mixed>
     */
    public static function merge(array $saved, array $patch): array
    {
        $config = array_replace_recursive($saved, $patch);
        if (\array_key_exists('breakpoints', $patch['avatar'] ?? [])) {
            $config['avatar']['breakpoints'] = $patch['avatar']['breakpoints'];
        }

        return $config;
    }

    /**
     * Copy only supported fields, filling omitted values and replacing lists.
     *
     * @param  array<string, mixed>  $source
     * @param  array<string, mixed>  $defaults
     * @return array<string, mixed>
     */
    public static function complete(array $source, array $defaults): array
    {
        $result = [];
        foreach ($defaults as $key => $default) {
            $value = \array_key_exists($key, $source) ? $source[$key] : $default;
            $result[$key] = \is_array($default) && ! array_is_list($default)
                ? self::complete(\is_array($value) ? $value : [], $default)
                : $value;
        }

        return $result;
    }
}
