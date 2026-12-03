<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\LegalType;
use App\Models\Legal;
use App\Models\Page;
use App\Theming\ValidThemeScope;
use Illuminate\Http\Request;

readonly class LegalPageService
{
    public function __construct(
        private FontService $fontService,
        private MediaDeliveryService $delivery,
        private LegalService $legalService,
    ) {}

    public function findPublishedPage(string $slug): ?Page
    {
        return Page::withoutGlobalScope(ValidThemeScope::class)
            ->where('slug', $slug)
            ->where('is_published', true)
            ->first();
    }

    public function findActiveLegal(Page $page, LegalType $type): ?Legal
    {
        $legals = $page
            ->legals()
            ->ofType($type)
            ->get();

        if ($legals->count() !== 1) {
            return null;
        }

        $legal = $legals->first();

        return $legal !== null && ($legal->type === LegalType::Imprint || $legal->is_active) ? $legal : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function viewData(Request $request, Page $page, Legal $legal): array
    {
        $themeConfig = $page->theme_config ?? [];
        $themeConfig['background'] = match ($themeConfig['background'] ?? null) {
            'profile_pic' => 'profile_pic',
            'custom' => 'custom',
            default => 'gradient',
        };
        $backgroundPath = match ($themeConfig['background']) {
            'profile_pic' => $page->image_path,
            'custom' => $page->background_path,
            default => null,
        };
        $backgroundUrl = $this->delivery->viewUrl($backgroundPath, $page);
        $displayPage = clone $page;
        $displayPage->theme_config = $themeConfig;

        return [
            'page' => $displayPage,
            'backgroundUrl' => $backgroundUrl,
            'backgroundMimeType' => $backgroundUrl === null ? null : $this->delivery->mimeType($backgroundPath),
            'profileImageUrl' => $this->delivery->viewUrl($page->image_path, $page),
            'legal' => $legal,
            'legalContent' => $this->legalService->resolvedContent($legal, $request->getPreferredLanguage(['en', 'de']) ?? 'en', $page),
            'gradient' => ThemeService::resolveGradient($themeConfig),
            'fontConfig' => $this->fontService->resolveForPage($page),
            'locale' => $request->getPreferredLanguage(['en', 'de']) ?? 'en',
        ];
    }
}
