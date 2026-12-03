<?php

declare(strict_types=1);

namespace App\Theming\Review;

use App\Theming\Assets\ThemeAssetPolicy;
use App\Theming\Assets\ThemeCssPolicy;
use App\Theming\Assets\ThemePackageSnapshot;
use App\Theming\Manifest\SpdxExpression;
use App\Theming\Presentation\PresentationImage;
use App\Theming\Theme;
use Dom\HTMLDocument;
use RuntimeException;

final readonly class ThemeContractCheck
{
    public function __construct(
        private PhpPresentationPolicy $php,
    ) {}

    /** @return array{files: array<string, string>, javascript: list<array{source: string, expression: bool}>} */
    public function inspect(Theme $theme): array
    {
        $snapshot = ThemePackageSnapshot::capture($theme->path);
        if (! $theme->valid || $snapshot->faults !== [] || $snapshot->revision !== $theme->revision) {
            throw new RuntimeException(
                'Invalid or changing package: '.implode('; ', [...$theme->faults, ...$snapshot->faults]),
            );
        }
        if (! SpdxExpression::isValid($theme->license) || trim($snapshot->files['LICENSE'] ?? '') === '') {
            throw new RuntimeException('Review requires SPDX license and bundled LICENSE.');
        }
        $javascript = [];
        foreach ($snapshot->files as $path => $source) {
            $blade =
                in_array($path, ['theme.blade.php', 'css.blade.php'], true)
                || preg_match('~\Apartials/(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+\.blade\.php\z~', $path) === 1;
            if (
                ! $blade
                && ! ThemeAssetPolicy::isAssetPath($path)
                && ! PresentationImage::isRootPath($path)
                && ! in_array($path, ['theme.toml', 'LICENSE', 'NOTICE', 'AUTHORS', 'README.md', 'README.de.md'], true)
                && preg_match('~\ALICENSES/[a-zA-Z0-9_.-]+\.txt\z~', $path) !== 1
            ) {
                throw new RuntimeException('Unsupported package file: '.$path);
            }
            if ($blade) {
                $this->php->check($source, $theme->slug);
                if ($path !== 'css.blade.php') {
                    $javascript = [...$javascript, ...$this->markup($source)];
                }
            } elseif (str_ends_with($path, '.js')) {
                $javascript[] = ['source' => $source, 'expression' => false];
            }
        }

        return [
            'files' => array_map(fn (string $bytes): string => hash('sha256', $bytes), $snapshot->files),
            'javascript' => $javascript,
        ];
    }

    public function checkRenderedMarkup(string $html): void
    {
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
        foreach ($document->getElementsByTagName('*') as $element) {
            if (in_array(
                strtolower($element->localName),
                [
                    'script',
                    'iframe',
                    'object',
                    'embed',
                    'base',
                    'meta',
                    'link',
                    'form',
                    'style',
                    'animate',
                    'set',
                    'animatetransform',
                    'animatemotion',
                ],
                true,
            )) {
                throw new RuntimeException('Active rendered theme element is forbidden.');
            }
            foreach ($element->attributes as $attribute) {
                $name = strtolower($attribute->name);
                $previewLinkGuard =
                    $element->localName === 'a'
                    && $name === 'onclick'
                    && $attribute->value === 'event.preventDefault()';
                if (
                    str_starts_with($name, 'on')
                    && ! $previewLinkGuard
                    || in_array($name, ['srcdoc', 'ping', 'action', 'formaction', 'srcset', 'background'], true)
                ) {
                    throw new RuntimeException('Active rendered theme attribute is forbidden: '.$name);
                }
                if (
                    in_array($name, ['href', 'xlink:href'], true)
                    && ! str_starts_with($attribute->value, '#')
                    && ! in_array(
                        strtolower((string) parse_url($attribute->value, PHP_URL_SCHEME)),
                        ['http', 'https', 'mailto', 'tel'],
                        true,
                    )
                ) {
                    throw new RuntimeException('Unsupported rendered navigation URL.');
                }
            }
            if (
                $element->hasAttribute('style')
                && ! new ThemeCssPolicy()->isSafe($element->getAttribute('style'), 'theme.blade.php', [], true)
            ) {
                throw new RuntimeException('Rendered inline CSS must not load resources.');
            }
        }
    }

    /** @return list<array{source: string, expression: bool}> */
    private function markup(string $source): array
    {
        $this->staticMarkupStructure($source);
        $document = HTMLDocument::createFromString($source, LIBXML_NOERROR, 'UTF-8');
        $javascript = [];
        foreach ($document->getElementsByTagName('*') as $element) {
            if (in_array(
                $element->localName,
                [
                    'script',
                    'iframe',
                    'object',
                    'embed',
                    'base',
                    'meta',
                    'link',
                    'form',
                    'style',
                    'animate',
                    'set',
                    'animatetransform',
                    'animatemotion',
                ],
                true,
            )) {
                throw new RuntimeException('Theme-owned active resource element is forbidden: '.$element->tagName);
            }
            foreach ($element->attributes as $attribute) {
                $name = strtolower($attribute->name);
                $value = $attribute->value;
                if (
                    str_starts_with($name, 'on')
                    || in_array($name, ['srcdoc', 'ping', 'action', 'formaction', 'srcset', 'background'], true)
                ) {
                    throw new RuntimeException('Theme-owned browser capability is forbidden: '.$name);
                }
                if (
                    in_array($name, ['src', 'poster'], true)
                    && preg_match(
                        '/\A\s*{{\s*\$(?:profileImageUrl|backgroundUrl|qrCodeUrl|themeAssets\[[^\]]+\])\s*}}\s*\z/',
                        $value,
                    ) !== 1
                ) {
                    throw new RuntimeException('Resource must come from a prepared core URL: '.$name);
                }
                if (
                    in_array($name, ['href', 'xlink:href'], true)
                    && preg_match('/\A#[a-zA-Z0-9_-]*\z/', $value) !== 1
                    && preg_match('/\A\s*{{\s*\$link->url\s*}}\s*\z/', $value) !== 1
                ) {
                    throw new RuntimeException('Navigation must use a prepared link URL or a local fragment.');
                }
                if (str_starts_with($element->localName, 'x-') && str_starts_with($name, ':')) {
                    continue;
                }
                if (str_starts_with($name, 'x-') || str_starts_with($name, '@') || str_starts_with($name, ':')) {
                    if (
                        ! in_array(
                            $name,
                            [
                                'x-data',
                                'x-init',
                                'x-show',
                                'x-text',
                                'x-ref',
                                'x-cloak',
                                'x-transition',
                                'x-ignore',
                                'x-bind:class',
                                ':class',
                            ],
                            true,
                        )
                        && ! str_starts_with($name, '@')
                        && ! str_starts_with($name, 'x-on:')
                    ) {
                        throw new RuntimeException('Unsupported Alpine directive: '.$name);
                    }
                    if (! in_array($name, ['x-ref', 'x-cloak', 'x-transition', 'x-ignore'], true) && $value !== '') {
                        $scopes = [];
                        for ($ancestor = $element; $ancestor !== null; $ancestor = $ancestor->parentElement) {
                            if (! $ancestor->hasAttribute('x-data')) {
                                continue;
                            }

                            $scopes[] = $ancestor->getAttribute('x-data');
                        }
                        $javascript[] = ['source' => $value, 'expression' => true, 'scopes' => $scopes];
                    }
                }
            }
        }

        return $javascript;
    }

    private function staticMarkupStructure(string $source): void
    {
        $source = preg_replace('/{{--.*?--}}/s', '', $source);
        $inTag = false;
        $quote = null;
        for ($index = 0, $length = strlen($source); $index < $length; $index++) {
            $character = $source[$index];
            if (! $inTag) {
                if ($character === '<' && preg_match('/[a-zA-Z!\/?{]/', $source[$index + 1] ?? '') === 1) {
                    $inTag = true;
                }

                continue;
            }
            if ($quote !== null) {
                if ($character === $quote) {
                    $quote = null;
                }

                continue;
            }
            if (in_array(substr($source, $index, 2), ['{{', '{!', '<?'], true)) {
                throw new RuntimeException('Theme tag names, attribute names and unquoted values must be static.');
            }
            if ($character === '"' || $character === "'") {
                $quote = $character;
            } elseif ($character === '>') {
                $inTag = false;
            }
        }
    }
}
