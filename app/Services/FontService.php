<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Page;
use App\Theming\DesignConfigResolver;
use App\Theming\ThemeRegistry;

class FontService
{
    /**
     * @var array<string, array{family: string, file: string, fixedWeight?: int, style?: string}>
     */
    private const FONTS = [
        'geist' => ['family' => 'Geist', 'file' => 'GeistVF.woff2'],
        'inter' => ['family' => 'Inter', 'file' => 'InterVF.woff2'],
        'cascadiaMono' => ['family' => 'Cascadia Mono', 'file' => 'CascadiaMonoVF.woff2'],
        'habibi' => ['family' => 'Habibi', 'file' => 'Habibi.woff2', 'fixedWeight' => 400],
        'archivo' => ['family' => 'Archivo', 'file' => 'ArchivoVF.woff2'],
        'dmSans' => ['family' => 'DM Sans', 'file' => 'DMSansVF.woff2'],
        'saria' => ['family' => 'Saria', 'file' => 'SariaVF.woff2'],
        'cause' => ['family' => 'Cause', 'file' => 'CauseVF.woff2'],
        'googleSansFlex' => ['family' => 'Google Sans Flex', 'file' => 'GoogleSansFlexVF.woff2'],
        'roboto' => ['family' => 'Roboto', 'file' => 'RobotoVF.woff2'],
        'quanticoRegular' => [
            'family' => 'Quantico Regular',
            'file' => 'Quantico/Quantico-Regular.woff2',
            'fixedWeight' => 400,
            'style' => 'normal',
        ],
        'quanticoBold' => [
            'family' => 'Quantico Bold',
            'file' => 'Quantico/Quantico-Bold.woff2',
            'fixedWeight' => 700,
            'style' => 'normal',
        ],
        'quanticoItalic' => [
            'family' => 'Quantico Italic',
            'file' => 'Quantico/Quantico-Italic.woff2',
            'fixedWeight' => 400,
            'style' => 'italic',
        ],
        'quanticoBoldItalic' => [
            'family' => 'Quantico Bold Italic',
            'file' => 'Quantico/Quantico-BoldItalic.woff2',
            'fixedWeight' => 700,
            'style' => 'italic',
        ],
        'abel' => ['family' => 'Abel', 'file' => 'Abel/Abel-Regular.woff2', 'fixedWeight' => 400, 'style' => 'normal'],
        'domine' => ['family' => 'Domine', 'file' => 'DomineVF.woff2'],
        'merriweather' => ['family' => 'Merriweather', 'file' => 'MerriweatherVF,wght.woff2'],
        'playfairDisplay' => ['family' => 'Playfair Display', 'file' => 'PlayfairDisplayVF.woff2'],
        'cormorantGaramond' => ['family' => 'Cormorant Garamond', 'file' => 'CormorantGaramondVF.woff2'],
        'geistMono' => ['family' => 'Geist Mono', 'file' => 'GeistMonoVF.woff2'],
        'jetBrainsMono' => ['family' => 'JetBrains Mono', 'file' => 'JetBrainsMonoVF.woff2'],
    ];

    public function __construct(
        private readonly ThemeRegistry $themeRegistry,
        private readonly DesignConfigResolver $resolver,
    ) {}

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::FONTS);
    }

    /** @return list<array{value: string, name: string, fixed_weight: int|null}> */
    public static function options(): array
    {
        return array_map(static fn (string $key): array => [
            'value' => $key,
            'name' => self::FONTS[$key]['family'],
            'fixed_weight' => self::FONTS[$key]['fixedWeight'] ?? null,
        ], self::keys());
    }

    /**
     * @return array{
     *     head: array{key: string, family: string, file: string, url: string, fixedWeight: int|null, style: string, weight: int},
     *     body: array{key: string, family: string, file: string, url: string, fixedWeight: int|null, style: string, weight: int}
     * }
     */
    public function resolveForPage(Page $page): array
    {
        return $this->fonts($this->resolver->resolve(
            $page->theme_config ?? [],
            $this->themeRegistry->get($page->theme),
        )->values['font']);
    }

    /**
     * The core default fonts, for surfaces without a page such as the instance legal pages.
     *
     * @return array{
     *     head: array{key: string, family: string, file: string, url: string, fixedWeight: int|null, style: string, weight: int},
     *     body: array{key: string, family: string, file: string, url: string, fixedWeight: int|null, style: string, weight: int}
     * }
     */
    public function resolveDefault(): array
    {
        return $this->fonts($this->resolver->resolve([], null)->values['font']);
    }

    /**
     * @param  array{head: array{family: string, weight: int}, body: array{family: string, weight: int}}  $font
     * @return array{
     *     head: array{key: string, family: string, file: string, url: string, fixedWeight: int|null, style: string, weight: int},
     *     body: array{key: string, family: string, file: string, url: string, fixedWeight: int|null, style: string, weight: int}
     * }
     */
    private function fonts(array $font): array
    {
        return [
            'head' => $this->font($font['head']),
            'body' => $this->font($font['body']),
        ];
    }

    /**
     * @param  array{family: string, weight: int}  $config
     * @return array{key: string, family: string, file: string, url: string, fixedWeight: int|null, style: string, weight: int}
     */
    private function font(array $config): array
    {
        $validKey = $this->validKey($config['family'], 'geist');

        $font = self::FONTS[$validKey];

        return [
            'key' => $validKey,
            ...$font,
            'url' => '/fonts/'.$font['file'],
            'fixedWeight' => $font['fixedWeight'] ?? null,
            'style' => $font['style'] ?? 'normal',
            'weight' => $font['fixedWeight'] ?? $config['weight'],
        ];
    }

    private function validKey(mixed $key, string $fallback): string
    {
        if (\is_string($key) && \array_key_exists($key, self::FONTS)) {
            return $key;
        }

        return $fallback;
    }
}
