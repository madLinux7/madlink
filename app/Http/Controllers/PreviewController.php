<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Page;
use App\Services\PageViewDataService;
use App\Theming\ThemeRegistry;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Throwable;

final class PreviewController extends Controller
{
    public function __construct(
        private readonly ThemeRegistry $themeRegistry,
        private readonly PageViewDataService $pageViewDataService,
    ) {}

    public function show(Request $request, Page $page): View|Response
    {
        // Bypass ValidThemeScope so an authorized account can load a faulty-theme page
        // for preview; if the theme is faulty we cannot render its blade, so 503.
        Gate::authorize('preview', $page);

        if (! $this->themeRegistry->isValid($page->theme)) {
            return $this->unavailable($page);
        }

        $links = $page
            ->links()
            ->where('is_visible', true)
            ->orderBy('sort_order')
            ->get();

        try {
            return response()->view('pages.show', $this->pageViewDataService->viewData(
                $request,
                $page,
                $links,
                true,
                false,
            ));
        } catch (Throwable $exception) {
            report($exception);

            return $this->unavailable($page);
        }
    }

    private function unavailable(Page $page): Response
    {
        return response()->view(
            'errors.theme-unavailable',
            [
                'previewPageId' => $page->id,
                'themeSlug' => $page->theme,
                'themeRevision' => ($this->themeRegistry->withFaulty()[$page->theme] ?? null)->revision ?? 'missing',
            ],
            503,
        );
    }
}
