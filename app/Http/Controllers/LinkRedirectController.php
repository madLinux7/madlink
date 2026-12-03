<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\GlobalSetting;
use App\Http\Requests\LinkClickRequest;
use App\Models\Link;
use App\Models\LinkClick;
use App\Services\GlobalSettingsService;
use App\Services\PageViewEuAttributionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class LinkRedirectController extends Controller
{
    public function redirect(Request $request, Link $link): RedirectResponse|Response
    {
        $this->assertVisible($link);
        $utms = PageViewEuAttributionService::filteredUtms($request->query());
        $strict = app(GlobalSettingsService::class)->enabled(GlobalSetting::StrictEuComplianceMode);
        if ($strict && $utms !== []) {
            return response()->view('pages.link-redirect', [
                'link' => $link,
                'utms' => $utms,
            ])->header('Referrer-Policy', 'no-referrer');
        }

        $this->recordClick($link, $strict ? [] : $utms);
        $url = $link->url;
        if ($link->page->forward_utms && ! $strict && $utms !== []) {
            $fragment = '';
            $hashPos = strpos($url, '#');
            if ($hashPos !== false) {
                $fragment = substr($url, $hashPos);
                $url = substr($url, 0, $hashPos);
            }
            $url .= (str_contains($url, '?') ? '&' : '?').http_build_query($utms).$fragment;
        }

        return redirect()->away($url)->header('Referrer-Policy', 'no-referrer');
    }

    public function track(LinkClickRequest $request, Link $link): Response
    {
        $this->assertVisible($link);
        $data = $request->validated();
        $allowed = ! app(GlobalSettingsService::class)->enabled(GlobalSetting::StrictEuComplianceMode)
            || ($request->boolean('statistics_consent')
                && $request->integer('information_version') === PageViewEuAttributionService::INFORMATION_VERSION);
        $this->recordClick($link, $allowed ? $data : []);

        return response()->noContent()->header('Referrer-Policy', 'no-referrer');
    }

    private function assertVisible(Link $link): void
    {
        abort_unless(
            Link::query()->whereKey($link->id)->publiclyVisible()
                ->whereHas('page', fn (Builder $query): Builder => $query->where('is_published', true))->exists(),
            404,
        );
    }

    /** @param array<string, mixed> $utms */
    private function recordClick(Link $link, array $utms): void
    {
        LinkClick::create([
            'link_id' => $link->id,
            'page_id' => $link->page_id,
            ...PageViewEuAttributionService::utmValues($utms),
            'clicked_at' => now(),
        ]);
    }
}
