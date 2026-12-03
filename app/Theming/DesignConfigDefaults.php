<?php

declare(strict_types=1);

namespace App\Theming;

/** Core fallbacks shared by display preparation and explicit design resets. */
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
                'shadow_type' => 'drop_right',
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

    /**
     * Disable custom modes while retaining every stored custom value.
     * @param array<string, mixed> $saved
     * @return array<string, mixed>
     */
    public static function reset(array $saved, Theme $theme): array
    {
        $reset = array_replace($saved, self::forTheme($theme));
        foreach (['font', 'avatar'] as $group) {
            $reset[$group] = [...($saved[$group] ?? []), 'custom' => false];
        }
        $reset['link_button'] = [
            ...($saved['link_button'] ?? []),
            'form' => $reset['link_button']['form'],
            'type' => $reset['link_button']['type'],
        ];
        foreach ([
            'gap_x_custom',
            'gap_y_custom',
            'shadow_custom',
            'color_custom',
            'text_color_custom',
            'shadow_color_custom',
        ] as $flag) {
            $reset['link_button'][$flag] = false;
        }

        return $reset;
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
            $value = array_key_exists($key, $source) ? $source[$key] : $default;
            $result[$key] = is_array($default) && ! array_is_list($default)
                ? self::complete(is_array($value) ? $value : [], $default)
                : $value;
        }

        return $result;
    }
}
