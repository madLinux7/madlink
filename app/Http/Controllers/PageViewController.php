<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\GlobalSetting;
use App\Models\Page;
use App\Services\GeoIpService;
use App\Services\GlobalSettingsService;
use App\Services\PageViewEuAttributionService;
use App\Services\PageViewDataService;
use App\Theming\ThemeRegistry;
use App\Theming\ValidThemeScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

final class PageViewController extends Controller
{
    public function __construct(
        private readonly ThemeRegistry $themeRegistry,
        private readonly PageViewDataService $pageViewDataService,
    ) {}

    public function show(Request $request, string $slug): View|RedirectResponse|Response
    {
        return $this->themeRegistry->locked(function () use ($request, $slug): View|RedirectResponse|Response {
            // Bypass ValidThemeScope so a published faulty-theme page is reachable
            // here, then decide between 503 (faulty theme) and normal render.
            $page = Page::withoutGlobalScope(ValidThemeScope::class)
                ->where('slug', $slug)
                ->where('is_published', true)
                ->first();

            if ($page === null) {
                abort(404);
            }

            if (! $this->themeRegistry->isValid($page->theme)) {
                return $this->unavailable($page);
            }

            try {
                return $this->renderPage($request, $page);
            } catch (Throwable $exception) {
                report($exception);

                return $this->unavailable($page);
            }
        });
    }

    private function unavailable(Page $page): Response
    {
        return response()->view(
            'errors.theme-unavailable',
            [
                'publicPageId' => $page->id,
                'themeSlug' => $page->theme,
                'themeRevision' => ($this->themeRegistry->withFaulty()[$page->theme] ?? null)->revision ?? 'missing',
            ],
            503,
        );
    }

    private function renderPage(Request $request, Page $page): Response
    {
        $links = $page
            ->links()
            ->publiclyVisible()
            ->orderBy('sort_order')
            ->get();

        // Share the page with TrackPageView middleware (runs after response)
        $request->attributes->set('_tracked_page', $page);

        $strict = app(GlobalSettingsService::class)->enabled(GlobalSetting::StrictEuComplianceMode);
        $utms = PageViewEuAttributionService::filteredUtms($request->query());

        if ($page->forward_utms && ! $strict) {
            $utmParams = array_filter($utms);
            if (! empty($utmParams)) {
                $utmString = http_build_query($utmParams);
                foreach ($links as $link) {
                    $url = $link->url;
                    $hashPos = strpos($url, '#');
                    $fragment = '';
                    if ($hashPos !== false) {
                        $fragment = substr($url, $hashPos);
                        $url = substr($url, 0, $hashPos);
                    }
                    $separator = str_contains($url, '?') ? '&' : '?';
                    $link->url = $url.$separator.$utmString.$fragment;
                }
            }
        }

        return DB::transaction(function () use ($request, $page, $links, $strict, $utms): Response {
            $token = null;
            if ($strict && $utms !== []) {
                $referrer = $request->header('referer');
                $host = $referrer ? parse_url($referrer, PHP_URL_HOST) : null;
                $ip = $request->ip();
                $token = app(PageViewEuAttributionService::class)->record($page, [
                    'visited_at' => now(),
                    'referrer' => is_string($host) ? $host : null,
                    'country' => $ip ? app(GeoIpService::class)->resolveCountry($ip) : null,
                ], $utms);
                $request->attributes->set('_view_recorded', true);
            }

            return response()->view('pages.show', [
                ...$this->pageViewDataService->viewData($request, $page, $links, false),
                'marketingToken' => $token,
                'marketingUtms' => $utms,
            ])->header('Referrer-Policy', 'no-referrer');
        }, 5);
    }
}
