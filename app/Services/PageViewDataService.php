<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Link;
use App\Models\Media;
use App\Models\Page;
use App\Theming\Assets\ThemePackage;
use App\Theming\Rendering\DisplayDataFactory;
use App\Theming\Rendering\LinkDisplay;
use App\Theming\Rendering\ThemeRenderer;
use App\Theming\ThemeRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use InvalidArgumentException;

readonly class PageViewDataService
{
    public function __construct(
        private MediaDeliveryService $delivery,
        private AvatarService $avatarService,
        private ColorService $colorService,
        private FontService $fontService,
        private LegalService $legalService,
        private PageQrCodeService $pageQrCodeService,
        private ThemeRegistry $themes,
        private ThemePackage $packages,
        private DisplayDataFactory $displays,
        private ThemeRenderer $renderer,
    ) {}

    /**
     * @param  Collection<int, Link>  $links
     * @param  bool  $allowWrites  Retained for existing callers; display preparation never persists normalized values.
     * @return array<string, mixed>
     */
    public function viewData(
        Request $request,
        Page $page,
        Collection $links,
        bool $isPreview,
        bool $allowWrites = true,
    ): array {
        return $this->themes->locked(function () use ($request, $page, $links, $isPreview): array {
            $delivery = $this->delivery;
            $delivery->preload($page);

            $theme = $this->themes->get($page->theme);
            if ($theme === null || ! $theme->valid) {
                throw new InvalidArgumentException('The selected theme is unavailable.');
            }

            $design = $this->displays->design($page, $theme);
            $locale = $request->getPreferredLanguage(['en', 'de']) ?? 'en';
            $paths = array_filter([
                $page->image_path,
                $page->background_path,
                $page->og_image_path,
                ...$links->pluck('thumbnail_path')->all(),
            ]);
            $media = $paths === []
                ? collect()
                : Media::query()
                    ->where('account_owner_id', $page->owner_user_id)
                    ->whereNull('pending_deletion_at')
                    ->whereIn('path', $paths)
                    ->get()
                    ->keyBy('path');
            $source = fn (?string $path): ?string => $path !== null && $media->has($path)
                ? $delivery->viewUrl($path, $page)
                : null;
            $attributes = $page->getAttributes();
            $profileImageUrl = $isPreview && \array_key_exists('preview_image_url', $attributes)
                ? $attributes['preview_image_url']
                : $source($page->image_path);
            $customBackgroundUrl = $isPreview && \array_key_exists('preview_background_url', $attributes)
                ? $attributes['preview_background_url']
                : $source($page->background_path);
            $backgroundUrl = match ($design['background']) {
                'profile_pic' => $profileImageUrl,
                'custom' => $customBackgroundUrl,
                default => null,
            };
            $backgroundMimeType = $backgroundUrl === null
                ? null
                : match ($design['background']) {
                    'profile_pic' => $attributes['preview_image_mime_type'] ?? $media->get($page->image_path)?->mime_type,
                    'custom' => $attributes['preview_background_mime_type']
                        ?? $media->get($page->background_path)?->mime_type,
                    default => null,
                };

            $corePage = clone $page;
            $coreConfig = $design;
            if ($backgroundUrl === null) {
                $coreConfig['background'] = 'gradient';
            }
            $computedAccent = $page->theme_config['computed_accent_color'] ?? null;
            if (
                $backgroundUrl !== null
                && \is_string($computedAccent)
                && preg_match('/\A#[0-9a-fA-F]{6}\z/', $computedAccent)
            ) {
                $coreConfig['computed_accent_color'] = $computedAccent;
            }
            $corePage->theme_config = $coreConfig;
            $corePage->image_path = $profileImageUrl !== null ? $page->image_path : null;
            $corePage->background_path = $customBackgroundUrl !== null ? $page->background_path : null;
            $accentColor = $this->colorService->resolveAccentColor($corePage, false);
            $backgroundAccent = $coreConfig['background'] === 'gradient'
                ? ColorService::resolveAccentColorFromGradient($coreConfig)
                : $coreConfig['computed_accent_color'] ?? $accentColor;
            $legalData = $this->legalService->publicPageData($page, $locale);

            $themeContext = [
                'page' => $this->displays->page($page, $design),
                'links' => $links->map(function (Link $link) use ($isPreview, $source): LinkDisplay {
                    $attributes = $link->getAttributes();
                    $thumbnail = $isPreview && \array_key_exists('preview_thumbnail_url', $attributes)
                        ? $attributes['preview_thumbnail_url']
                        : $source($link->thumbnail_path);

                    return $this->displays->link($link, $thumbnail);
                })->values()->all(),
                'profileImageUrl' => $profileImageUrl,
                'backgroundUrl' => $backgroundUrl,
                'backgroundMimeType' => $backgroundMimeType,
                'qrCodeUrl' => $this->pageQrCodeService->url($page),
                'gradient' => ThemeService::resolveGradient($design),
                'accentColor' => $accentColor,
                'fontConfig' => $this->displays->fonts($this->fontService->resolveForPage($page)),
                'linkButtonConfig' => $this->displays->buttons($design, $accentColor, $backgroundAccent),
                'avatarBorderRadius' => $this->avatarService->resolveBorderRadius($page),
                'avatarBreakpointClass' => $theme->avatarCustomizable
                    ? $this->avatarService->resolveBreakpointClass($corePage)
                    : null,
                'avatarBreakpoints' => $theme->avatarCustomizable ? $this->avatarService->resolveBreakpoints($page) : [],
                'legals' => $this->displays->legals($page, $legalData, $locale),
                'locale' => $locale,
                'isPreview' => $isPreview,
                'previewTemplateLink' => $isPreview ? new LinkDisplay(null, '__preview_link__', '', '#') : null,
                'themeAssets' => $this->packages->assetMap($theme),
            ];

            return [
                ...$themeContext,
                'themeContext' => $themeContext,
                'strictEuCompliance' => $themeContext['page']->marketing_preferences,
                'forwardUtms' => $page->forward_utms,
                ...(
                    $isPreview
                        ? ['previewSchedules' => [
                            'now' => now()->getTimestampMs(),
                            'links' => $links
                                ->filter(fn (Link $link): bool => $link->is_visible)
                                ->mapWithKeys(fn (Link $link): array => [
                                    $link->getAttributes()['preview_client_key'] ?? $link->id => [
                                        'start' => $link->schedule_start?->getTimestampMs(),
                                        'end' => $link->schedule_end?->getTimestampMs(),
                                    ],
                                ])
                                ->all(),
                        ]] : []
                ),
                'theme' => $theme,
                'seoTitle' => $page->seo_title ?? $page->title,
                'seoDescription' => $page->seo_description ?? $page->bio,
                // custom_css is stored sanitized; escaping < keeps it inside the <style> element.
                'safePageCss' => str_replace('<', '\\3C ', $page->custom_css ?? ''),
                'ogImageUrl' => $source($page->og_image_path),
                'hasLegalSheet' => $legalData['hasLegalSheet'],
                ...$this->renderer->render($theme, $themeContext),
            ];
        }, shared: true);
    }
}
