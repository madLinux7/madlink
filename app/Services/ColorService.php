<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\GradientPreset;
use App\Models\Page;
use App\Theming\ThemeRegistry;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class ColorService
{
    public function __construct(private readonly ImageProcessingService $images) {}

    /** Accent for dark backgrounds — white text/icons. */
    public const string LIGHT = '#ffffff';

    /** Accent for light backgrounds — near-black text/icons. */
    public const string DARK = '#1a1a2e';

    /**
     * Compute a contrasting accent color from the dominant color of an image.
     *
     * Uses libvips to downsample the image to 1×1 pixel (average color),
     * then applies the WCAG relative-luminance formula to decide
     * whether light or dark text provides better contrast.
     *
     * @param  string  $storagePath  Path relative to storage/app/private/
     */
    public function computeAccentFromImage(string $storagePath): string
    {
        return $this->computeAccentFromAbsolutePath(Storage::disk('local')->path(
            $storagePath,
        ));
    }

    public function computeAccentFromAbsolutePath(string $absolutePath): string
    {
        if (! file_exists($absolutePath)) {
            Log::warning('ColorService: image not found, falling back to LIGHT', [
                'path' => $absolutePath,
            ]);

            return self::LIGHT;
        }

        try {
            [$r, $g, $b] = $this->images->averageColor($absolutePath);
        } catch (\Throwable) {
            Log::warning('ColorService: could not read image, falling back to LIGHT', ['path' => $absolutePath]);

            return self::LIGHT;
        }

        return $this->contrastColorFromRgb($r, $g, $b);
    }

    /**
     * Resolve the accent color for a page, following the full resolution chain:
     *
     * 1. Manual override: accent_color_active + accent_color set → use it.
     * 2. Auto-detect based on theme and background type.
     * 3. Fallback → LIGHT (#ffffff).
     */
    public function resolveAccentColor(Page $page, bool $persistComputedColor = true): string
    {
        $config = $page->theme_config ?? [];

        // 1. Manual override
        if (! empty($config['accent_color_active']) && ! empty($config['accent_color'])) {
            return $config['accent_color'];
        }

        // 2. Theme-declared static accent (e.g. Aviditas always uses light)
        $theme = app(ThemeRegistry::class)->get($page->theme ?? '');
        if ($theme?->staticAccent === 'light') {
            return self::LIGHT;
        }
        if ($theme?->staticAccent === 'dark') {
            return self::DARK;
        }

        // 3. Auto-detect from background
        return $this->defaultAccentColorResolving($page, $config, $persistComputedColor);
    }

    /**
     * Default accent color resolving by background
     *
     * @param  array<string, mixed>  $config
     */
    private function defaultAccentColorResolving(Page $page, array $config, bool $persistComputedColor): string
    {
        $background = $config['background'] ?? 'gradient';

        return match ($background) {
            'gradient' => $this->resolveAccentColorFromGradient($config),
            'profile_pic' => $this->resolveAccentColorFromImage(
                $page,
                $config,
                $page->image_path,
                $persistComputedColor,
            ),
            'custom' => $this->resolveAccentColorFromImage(
                $page,
                $config,
                $page->background_path,
                $persistComputedColor,
            ),
            default => self::LIGHT,
        };
    }

    /**
     * @param  array<string, mixed>  $config
     */
    public static function resolveAccentColorFromGradient(array $config): string
    {
        $gradient = ThemeService::resolveGradient($config);

        if ($gradient->value === 'custom') {
            // TODO compute by first color?
            return self::LIGHT;
        }

        $preset = GradientPreset::tryFrom($gradient->value) ?? GradientPreset::BrandDefault;

        return $preset->accentColor();
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function resolveAccentColorFromImage(
        Page $page,
        array $config,
        ?string $imagePath,
        bool $persistComputedColor,
    ): string {
        if (! $imagePath) {
            return self::LIGHT;
        }

        if (! empty($config['computed_accent_color'])) {
            return $config['computed_accent_color'];
        }

        $computedColor = $this->computeAccentFromImage($imagePath);

        if (! $persistComputedColor) {
            return $computedColor;
        }

        return $this->storeComputedAccentColor($page, $config, $computedColor);
    }

    /**
     * Return the cached computed_accent_color or compute, store, and return it.
     *
     * @param  array<string, mixed>  $config
     */
    private function storeComputedAccentColor(Page $page, array $config, string $computedColor): string
    {
        $config['computed_accent_color'] = $computedColor;
        $page->update(['theme_config' => $config]);

        return $computedColor;
    }

    /**
     * Determine whether light or dark accent provides better contrast
     * against the given RGB color, using WCAG relative luminance.
     */
    private function contrastColorFromRgb(int $r, int $g, int $b): string
    {
        // sRGB → linear channel conversion
        $linearize = static function (float $channel): float {
            $c = $channel / 255.0;

            return $c <= 0.039_28
                ? $c / 12.92
                : (($c + 0.055) / 1.055) ** 2.4;
        };

        $luminance = (0.2126 * $linearize($r)) + (0.7152 * $linearize($g)) + (0.0722 * $linearize($b));

        // Same threshold as the JS getContrastTextColor: luminance > 0.179 → dark text
        return $luminance > 0.179 ? self::DARK : self::LIGHT;
    }
}
