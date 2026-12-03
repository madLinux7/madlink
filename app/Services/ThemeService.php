<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\GradientPreset;

class ThemeService
{
    public function listGradients(): array
    {
        return array_map(fn (GradientPreset $preset) => [
            'value' => $preset->value,
            'name' => $preset->displayName(),
            'css' => $preset->css(),
        ], GradientPreset::cases());
    }

    /**
     * Resolve a gradient descriptor into a value/name/css triplet.
     *
     * When theme_config.gradient is "custom" and theme_config.custom_gradient
     * is set, the custom CSS string is used directly. Otherwise the value is
     * matched against the GradientPreset enum.
     *
     * @param  array<string, mixed>  $themeConfig
     */
    public static function resolveGradient(array $themeConfig): GradientValue
    {
        $gradientValue = $themeConfig['gradient'] ?? GradientPreset::BrandDefault->value;

        if ($gradientValue === 'custom' && ! empty($themeConfig['custom_gradient'])) {
            return new GradientValue(
                'custom',
                'Custom',
                (string) $themeConfig['custom_gradient'],
            );
        }

        $gradient = GradientPreset::tryFrom($gradientValue) ?? GradientPreset::BrandDefault;

        return new GradientValue(
            $gradient->value,
            $gradient->displayName(),
            $gradient->css(),
        );
    }
}
