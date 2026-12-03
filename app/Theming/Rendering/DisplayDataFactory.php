<?php

declare(strict_types=1);

namespace App\Theming\Rendering;

use App\Enums\GlobalSetting;
use App\Enums\LegalType;
use App\Models\Link;
use App\Models\Page;
use App\Rules\SocialLinkUrl;
use App\Rules\SupportLinkValue;
use App\Services\ColorService;
use App\Services\CssSanitizer;
use App\Services\GlobalSettingsService;
use App\Theming\DesignConfigResolver;
use App\Theming\Theme;
use Illuminate\Contracts\Validation\Factory;
use Illuminate\Validation\Rule;

/** Copies explicitly supported values; models never leave this preparation layer. */
final readonly class DisplayDataFactory
{
    public function __construct(
        private CssSanitizer $css,
        private Factory $validator,
        private DesignConfigResolver $resolver,
    ) {}

    /** @return array<string, mixed> */
    public function design(Page $page, Theme $theme): array
    {
        $design = $this->resolver->resolve($page->theme_config ?? [], $theme)->values;

        if ($design['gradient'] === 'custom' && empty($design['custom_gradient'])) {
            $design['gradient'] = 'brand-default';
        }
        if ($design['accent_color'] === null) {
            $design['accent_color_active'] = false;
        }
        if ($theme->avatarCustomizable) {
            usort(
                $design['avatar']['breakpoints'],
                static fn (array $left, array $right): int => $right['x'] <=> $left['x'],
            );
        } else {
            $design['avatar'] = null;
        }

        return $design;
    }

    /** @param array<string, mixed> $design */
    public function page(Page $page, array $design): PageDisplay
    {
        return new PageDisplay(
            id: (string) $page->id,
            slug: $page->slug,
            title: $page->title,
            bio: $page->bio,
            theme: $page->theme,
            theme_config: $design,
            social_links: $this->entries($page->social_links ?? [], false),
            support_links: $this->entries($page->support_links ?? [], true),
            is_verified: (bool) $page->is_verified,
            public_url: $page->publicUrl(),
            marketing_preferences: app(GlobalSettingsService::class)->enabled(GlobalSetting::StrictEuComplianceMode),
        );
    }

    public function link(Link $link, ?string $thumbnailUrl): LinkDisplay
    {
        $attributes = $link->getAttributes();
        $draftKey = $attributes['preview_client_key'] ?? null;
        $id = $draftKey === null ? $link->id : null;
        $faviconPath = array_key_exists('preview_favicon_path', $attributes)
            ? $attributes['preview_favicon_path']
            : $link->favicon_path;
        $faviconUrl = is_string($faviconPath) && $faviconPath !== ''
            ? asset('storage/'.$faviconPath)
            : null;

        return new LinkDisplay(
            id: $id,
            key: $draftKey ?? $id,
            title: $link->title,
            url: preg_match(Link::URL_PATTERN, $link->url) === 1 ? $link->url : '#',
            thumbnail_url: $thumbnailUrl,
            favicon_url: $faviconUrl,
            thumbnail_position: $this->choice($link->thumbnail_position, ['left', 'right', 'none'], 'left'),
            thumbnail_type: $this->choice($link->thumbnail_type, ['rect', 'round', 'rounded'], 'rect'),
            favicon_position: $this->choice($link->favicon_position, ['top-left', 'top-right', 'none'], 'top-left'),
            title_position: $this->choice($link->title_position, ['center', 'top', 'bottom'], 'center'),
            hide_title: (bool) $link->hide_title,
            is_top: (bool) $link->is_top,
            sort_order: max(0, (int) $link->sort_order),
            custom_css: $this->css->sanitizeDeclarations($link->custom_css) ?: null,
        );
    }

    /**
     * @param  array<string, array<string, mixed>>  $fonts
     * @return array<string, array{key: string, family: string, url: string, fixedWeight: ?int, style: string, weight: int}>
     */
    public function fonts(array $fonts): array
    {
        $display = [];

        foreach (['head', 'body'] as $channel) {
            $font = $fonts[$channel];
            $display[$channel] = [
                'key' => $font['key'],
                'family' => $font['family'],
                'url' => $font['url'],
                'fixedWeight' => $font['fixedWeight'],
                'style' => $font['style'],
                'weight' => $font['weight'],
            ];
        }

        return $display;
    }

    /**
     * @param  array<string, mixed>  $legalData
     * @return list<array{type: string, title: string, url: string, is_external: bool, content_html: ?string}>
     */
    public function legals(Page $page, array $legalData, string $locale): array
    {
        return $legalData['footerLegals']->map(function (array $legal) use ($page, $legalData, $locale): array {
            /** @var LegalType $type */
            $type = $legal['type'];
            $content = null;

            if (! $legal['is_external']) {
                $content =
                    $type === LegalType::Imprint && $legalData['imprint'] !== null
                        ? view('components.legal.imprint', [
                            'legal' => $legalData['imprint'],
                            'locale' => $locale,
                        ])->render()
                        : $legalData['sheetLegals'][$type->value]['content_html'] ?? null;
            }

            return [
                'type' => $type->value,
                'title' => $type->labelForLocale($locale),
                'url' => $legal['is_external']
                    ? $legal['external_url']
                    : $page->publicUrl().'/'.$type->canonicalPath(),
                'is_external' => $legal['is_external'],
                'content_html' => $content,
            ];
        })->all();
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public function buttons(array $config, string $accent, string $backgroundAccent): array
    {
        $button = $config['link_button'];
        $background = $button['default_color'] !== null
            ? $button['default_color']
            : (in_array($accent, [ColorService::LIGHT, ColorService::DARK], true) ? $accent : $backgroundAccent);

        return [
            'margin_x' => $button['gap_x'],
            'gap' => $button['gap_y'],
            'form' => $button['form'],
            'shadow_type' => $button['shadow_type'],
            'type' => $button['type'],
            'default_color' => $button['default_color'],
            'default_text_color' => $button['default_text_color'],
            'shadow_color' => $button['shadow_color'],
            'background_color' => $background,
            'text_color' => $button['default_text_color'] !== null
                ? $button['default_text_color']
                : $this->contrastText($background),
            'effective_shadow_color' => $button['shadow_color'] !== null
                ? $button['shadow_color']
                : null,
        ];
    }

    /**
     * @param  list<mixed>  $entries
     * @return list<array{platform: string, url: string}>
     */
    private function entries(array $entries, bool $support): array
    {
        $result = [];

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $platform = $entry['platform'] ?? null;
            if (! $support && $platform === 'x') {
                $platform = 'twitter';
            }
            $entry = ['platform' => $platform, 'url' => $entry['url'] ?? null];
            $validation = $this->validator->make(['entry' => $entry], [
                'entry.platform' => [
                    'required',
                    'string',
                    Rule::in($support ? SupportLinkValue::PLATFORMS : SocialLinkUrl::PLATFORMS),
                ],
                'entry.url' => ['required', 'string', 'max:2048', $support ? new SupportLinkValue : new SocialLinkUrl],
            ]);

            if ($validation->passes()) {
                $result[] = $entry;
            }
        }

        return $result;
    }

    /** @param list<string> $choices */
    private function choice(mixed $value, array $choices, string $fallback): string
    {
        return in_array($value, $choices, true) ? $value : $fallback;
    }

    /** The shared button contrast calculation, previously executed inside Blade. */
    private function contrastText(string $color): string
    {
        if (preg_match('/\A[a-z]+\z/i', $color)) {
            return in_array(
                strtolower($color),
                [
                    'black',
                    'blue',
                    'blueviolet',
                    'brown',
                    'crimson',
                    'darkblue',
                    'darkgreen',
                    'darkmagenta',
                    'darkolivegreen',
                    'darkorchid',
                    'darkred',
                    'darkslateblue',
                    'darkslategray',
                    'darkslategrey',
                    'darkviolet',
                    'dimgray',
                    'dimgrey',
                    'firebrick',
                    'forestgreen',
                    'green',
                    'indigo',
                    'maroon',
                    'mediumblue',
                    'mediumvioletred',
                    'midnightblue',
                    'navy',
                    'purple',
                    'rebeccapurple',
                    'royalblue',
                    'saddlebrown',
                    'seagreen',
                    'sienna',
                    'slateblue',
                    'teal',
                ],
                true,
            )
                ? ColorService::LIGHT
                : ColorService::DARK;
        }

        if (str_starts_with($color, '#')) {
            $hex = substr($color, 1);
            if (strlen($hex) <= 4) {
                $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
            }
            $rgb = [
                hexdec(substr($hex, 0, 2)) / 255,
                hexdec(substr($hex, 2, 2)) / 255,
                hexdec(substr($hex, 4, 2)) / 255,
            ];
        } else {
            preg_match_all('/[+-]?(?:[0-9]+(?:\.[0-9]+)?|\.[0-9]+)(?:deg|grad|rad|turn|%)?/i', $color, $matches);
            $channels = $matches[0];
            if (str_starts_with(strtolower($color), 'rgb')) {
                $rgb = array_map(
                    static fn (string $channel): float => max(0, min(
                        1,
                        (float) $channel / (str_ends_with($channel, '%') ? 100 : 255),
                    )),
                    array_slice($channels, 0, 3),
                );
            } else {
                $hue = (float) $channels[0]
                * match (true) {
                    str_ends_with(strtolower($channels[0]), 'grad') => 0.9,
                    str_ends_with(strtolower($channels[0]), 'rad') => 180 / M_PI,
                    str_ends_with(strtolower($channels[0]), 'turn') => 360,
                    default => 1,
                };
                $hue = fmod(fmod($hue, 360) + 360, 360) / 60;
                $saturation = max(0, min(1, (float) $channels[1] / 100));
                $lightness = max(0, min(1, (float) $channels[2] / 100));
                $chroma = (1 - abs((2 * $lightness) - 1)) * $saturation;
                $secondary = $chroma * (1 - abs(fmod($hue, 2) - 1));
                $rgb = match ((int) $hue) {
                    0 => [$chroma, $secondary, 0],
                    1 => [$secondary, $chroma, 0],
                    2 => [0, $chroma, $secondary],
                    3 => [0, $secondary, $chroma],
                    4 => [$secondary, 0, $chroma],
                    default => [$chroma, 0, $secondary],
                };
                $rgb = array_map(static fn (float|int $channel): float => $channel + $lightness - ($chroma / 2), $rgb);
            }
        }
        $linear = static function (float $channel): float {
            return $channel <= 0.040_45 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
        };
        $luminance = (0.2126 * $linear($rgb[0])) + (0.7152 * $linear($rgb[1])) + (0.0722 * $linear($rgb[2]));

        return (1.05 / ($luminance + 0.05)) >= (($luminance + 0.05) / 0.059) ? ColorService::LIGHT : ColorService::DARK;
    }
}
