<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Page;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class AnalyticsService
{
    /** @return array{page_views: int, link_clicks: int, period: array{from: string, to: string}, daily: array} */
    public function getOverview(Page $page, Carbon $from, Carbon $to): array
    {
        $views = $this->events($page, $from, $to, false, ['date'])->select('date', 'count')->selectRaw("'views' as kind");
        $clicks = $this->events($page, $from, $to, true, ['date'])->select('date', 'count')->selectRaw("'clicks' as kind");
        $rows = DB::query()->fromSub($views->unionAll($clicks), 'events')
            ->select('date', 'kind')->selectRaw('SUM(count) as count')->groupBy('date', 'kind')->orderBy('date')->get();
        $daily = $rows->groupBy('date')->map(fn ($day, string $date): array => [
            'date' => $date,
            'views' => (int) $day->where('kind', 'views')->sum('count'),
            'clicks' => (int) $day->where('kind', 'clicks')->sum('count'),
        ])->values()->all();

        return [
            'page_views' => array_sum(array_column($daily, 'views')),
            'link_clicks' => array_sum(array_column($daily, 'clicks')),
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'daily' => $daily,
        ];
    }

    /** @return array{links: array} */
    public function getClicksByLink(Page $page, Carbon $from, Carbon $to): array
    {
        $counts = $this->events($page, $from, $to, true, ['link_id'])
            ->select('link_id')->selectRaw('SUM(count) as count')->groupBy('link_id')->pluck('count', 'link_id');
        $links = $page->links()->get()->map(fn ($link): array => [
            'link_id' => $link->id,
            'title' => $link->title,
            'url' => $link->url,
            'clicks' => (int) ($counts[$link->id] ?? 0),
        ])->sortByDesc('clicks')->values()->all();

        return ['links' => $links];
    }

    /** @return array{referrers: array} */
    public function getTopReferrers(Page $page, Carbon $from, Carbon $to): array
    {
        // The instance's own hosts are internal navigation, not outside sources.
        $ownHosts = array_filter([
            PageViewEuAttributionService::referrerHost(config()->string('app.url')),
            PageViewEuAttributionService::referrerHost((string) config('dashboard.origin')),
        ]);

        return ['referrers' => $this->dimensionCounts($page, $from, $to, 'referrer', 20, $ownHosts)];
    }

    /** @return array{countries: array} */
    public function getCountryBreakdown(Page $page, Carbon $from, Carbon $to): array
    {
        return ['countries' => $this->dimensionCounts($page, $from, $to, 'country')];
    }

    /** @return array{campaigns: array, sources: array, mediums: array, terms: array, contents: array} */
    public function getTopUtms(Page $page, Carbon $from, Carbon $to): array
    {
        $fields = PageViewEuAttributionService::UTM_FIELDS;
        $rows = $this->events($page, $from, $to, false, $fields)
            ->select($fields)->selectRaw('SUM(count) as count')->groupBy($fields)->get();
        $result = [];
        foreach (['campaigns' => 'utm_campaign', 'sources' => 'utm_source', 'mediums' => 'utm_medium', 'terms' => 'utm_term', 'contents' => 'utm_content'] as $key => $field) {
            $result[$key] = $rows->whereNotNull($field)->groupBy($field)->map(fn ($group, $term): array => [
                'term' => (string) $term,
                'count' => (int) $group->sum('count'),
            ])->sortByDesc('count')->take(20)->values()->all();
        }

        return $result;
    }

    /**
     * @param  array<int, string>  $excluded
     * @return array<int, array<string, int|string>>
     */
    private function dimensionCounts(Page $page, Carbon $from, Carbon $to, string $field, ?int $limit = null, array $excluded = []): array
    {
        $query = $this->events($page, $from, $to, false, [$field])->whereNotNull($field)->whereNotIn($field, $excluded)
            ->select($field)->selectRaw('SUM(count) as count')->groupBy($field)->orderByDesc('count');
        if ($limit !== null) {
            $query->limit($limit);
        }

        return $query->get()->map(fn ($row): array => [$field => (string) $row->{$field}, 'count' => (int) $row->count])->all();
    }

    /** @param array<int, string> $fields */
    private function events(Page $page, Carbon $from, Carbon $to, bool $clicks, array $fields): Builder
    {
        $rawTable = $clicks ? 'link_clicks' : 'page_views';
        $dailyTable = $clicks ? 'link_click_daily' : 'page_view_daily';
        $time = $clicks ? 'clicked_at' : 'visited_at';
        $rawFields = array_map(fn (string $field) => $field === 'date' ? DB::raw("DATE({$time}) as date") : $field, $fields);
        $rawGroups = array_map(fn (string $field) => $field === 'date' ? DB::raw("DATE({$time})") : $field, $fields);
        $raw = DB::table($rawTable)->where('page_id', $page->id)
            ->whereDate($time, '>=', $from->toDateString())->whereDate($time, '<=', $to->toDateString())
            ->select($rawFields)->selectRaw('COUNT(*) as count')->groupBy($rawGroups);
        $daily = DB::table($dailyTable)->where('page_id', $page->id)
            ->where('date', '>=', $from->toDateString())->where('date', '<=', $to->toDateString())
            ->select($fields)->addSelect('count');

        return DB::query()->fromSub($raw->unionAll($daily), 'analytics_events');
    }
}
