<?php

declare(strict_types=1);

namespace App\Theming\Rendering;

use App\Theming\Assets\ThemePackage;
use App\Theming\Distribution\ThemeStorage;
use App\Theming\Theme;
use Illuminate\Events\Dispatcher;
use Illuminate\View\Factory;
use InvalidArgumentException;

/** Isolates presentation data, not the PHP execution privileges of theme code. */
final readonly class ThemeRenderer
{
    public const array CONTEXT_KEYS = [
        'page',
        'links',
        'profileImageUrl',
        'backgroundUrl',
        'backgroundMimeType',
        'qrCodeUrl',
        'gradient',
        'accentColor',
        'fontConfig',
        'linkButtonConfig',
        'avatarBorderRadius',
        'avatarBreakpointClass',
        'avatarBreakpoints',
        'legals',
        'locale',
        'isPreview',
        'previewTemplateLink',
        'themeAssets',
    ];

    public function __construct(
        private Factory $views,
        private ThemeRenderScope $scope,
        private ThemeHookDiagnostics $hookDiagnostics,
    ) {}

    /**
     * @param  array<string, mixed>  $context
     * @return array{themeHtml: string, themeCss: string, backgroundHtml: string, qrHtml: string, legalSheetHtml: string, requiresAlpine: bool, themeDiagnostics: list<string>}
     */
    public function render(Theme $theme, array $context): array
    {
        return new ThemeStorage(\dirname($theme->path))->locked(function () use ($theme, $context): array {
            if (
                ! $theme->valid
                || new ThemePackage()->revision($theme->path) !== $theme->revision
                || array_diff(self::CONTEXT_KEYS, array_keys($context)) !== []
                || array_diff(array_keys($context), self::CONTEXT_KEYS) !== []
            ) {
                throw new InvalidArgumentException(
                    'Theme rendering requires a valid theme and its complete closed context.',
                );
            }

            return $this->scope->run(function () use ($theme, $context): array {
                // A separate factory also excludes globally shared data and view composers.
                // includeIsolated alone would still merge the application's shared variables.
                $finder = clone $this->views->getFinder();
                $finder->replaceNamespace('themes', \dirname($theme->path));
                $finder->flush();
                $views = new Factory($this->views->getEngineResolver(), $finder, new Dispatcher);
                $views->setContainer($this->views->getContainer());
                $themeHtml = $views->make($theme->viewName, $context)->render();
                $themeCss = $views->make($theme->cssViewName, $context)->render();
                $backgroundHtml = $this->fallback($views, 'page-background', $context, [
                    'page',
                    'gradient',
                    'profileImageUrl',
                    'backgroundUrl',
                    'backgroundMimeType',
                    'isPreview',
                ]);
                $qrHtml = $this->fallback($views, 'qr-code', $context, ['page', 'qrCodeUrl', 'locale', 'isPreview']);
                $legalSheetHtml = array_any($context['legals'], fn (array $legal): bool => ! $legal['is_external'])
                    ? $this->fallback($views, 'legal-sheet', $context, ['legals', 'locale', 'isPreview'])
                    : '';

                return [
                    'themeHtml' => $themeHtml,
                    'themeCss' => $themeCss,
                    'backgroundHtml' => $backgroundHtml,
                    'qrHtml' => $qrHtml,
                    'legalSheetHtml' => $legalSheetHtml,
                    'requiresAlpine' => $theme->requiresAlpine || $this->scope->requiresAlpine(),
                    'themeDiagnostics' => $this->hookDiagnostics->inspect($theme, $themeHtml, $context),
                ];
            });
        }, shared: true);
    }

    /**
     * @param  array<string, mixed>  $context
     * @param  list<string>  $keys
     */
    private function fallback(Factory $views, string $component, array $context, array $keys): string
    {
        return $this->scope->claimed($component)
            ? ''
            : $views->make('pages.components.'.$component, array_intersect_key($context, array_flip($keys)))->render();
    }
}
