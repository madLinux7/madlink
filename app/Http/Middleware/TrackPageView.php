<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\GlobalSetting;
use App\Models\Page;
use App\Models\PageView;
use App\Services\GeoIpService;
use App\Services\GlobalSettingsService;
use App\Services\PageViewEuAttributionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TrackPageView
{
    public function __construct(
        private readonly GeoIpService $geoIpService,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Only track successful page views (2xx responses)
        if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300) {
            return $response;
        }

        // Get the page set by PageViewController on request attributes
        $page = $request->attributes->get('_tracked_page');

        if (! $page instanceof Page || $request->attributes->get('_view_recorded', false)) {
            return $response;
        }

        // Extract referrer domain only (not full URL) — privacy-first
        $referrer = $request->header('referer');
        $referrerDomain = $referrer ? parse_url($referrer, PHP_URL_HOST) : null;

        // Resolve country from IP — IP is used only for this lookup and never stored
        $ip = $request->ip();
        $country = $ip ? $this->geoIpService->resolveCountry($ip) : null;

        PageView::create([
            'page_id' => $page->id,
            'referrer' => $referrerDomain,
            'country' => $country,
            ...PageViewEuAttributionService::utmValues(
                app(GlobalSettingsService::class)->enabled(GlobalSetting::StrictEuComplianceMode) ? [] : $request->query(),
            ),
            'visited_at' => now(),
        ]);

        return $response;
    }
}
