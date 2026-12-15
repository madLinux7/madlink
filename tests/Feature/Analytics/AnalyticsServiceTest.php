<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Models\Link;
use App\Models\LinkClick;
use App\Models\LinkClickDaily;
use App\Models\Page;
use App\Models\PageView;
use App\Models\PageViewDaily;
use App\Models\User;
use App\Services\AnalyticsService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Override;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class AnalyticsServiceTest extends TestCase
{
    use RefreshDatabase;

    private AnalyticsService $service;

    private Page $page;

    private User $user;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(AnalyticsService::class);
        $this->user = User::factory()->create();
        $this->page = Page::factory()->create();
    }

    // --- getOverview ---

    public function test_overview_returns_zero_for_empty_data(): void
    {
        $result = $this->service->getOverview($this->page, now()->subDays(30), now());

        $this->assertSame(0, $result['page_views']);
        $this->assertSame(0, $result['link_clicks']);
        $this->assertSame([], $result['daily']);
        $this->assertArrayHasKey('period', $result);
    }

    public function test_overview_counts_raw_page_views(): void
    {
        PageView::create(['page_id' => $this->page->id, 'visited_at' => now()]);
        PageView::create(['page_id' => $this->page->id, 'visited_at' => now()->subDay()]);
        PageView::create(['page_id' => $this->page->id, 'visited_at' => now()->subDays(2)]);

        $result = $this->service->getOverview($this->page, now()->subDays(30), now());

        $this->assertSame(3, $result['page_views']);
    }

    public function test_overview_counts_raw_link_clicks(): void
    {
        $link = Link::factory()->for($this->page)->create();

        LinkClick::create([
            'link_id' => $link->id,
            'page_id' => $this->page->id,
            'clicked_at' => now(),
        ]);
        LinkClick::create([
            'link_id' => $link->id,
            'page_id' => $this->page->id,
            'clicked_at' => now()->subDay(),
        ]);

        $result = $this->service->getOverview($this->page, now()->subDays(30), now());

        $this->assertSame(2, $result['link_clicks']);
    }

    public function test_overview_includes_aggregated_data(): void
    {
        PageViewDaily::create([
            'page_id' => $this->page->id,
            'date' => now()->subDays(10)->toDateString(),
            'referrer' => null,
            'country' => 'DE',
            'count' => 50,
        ]);

        $result = $this->service->getOverview($this->page, now()->subDays(30), now());

        $this->assertSame(50, $result['page_views']);
    }

    public function test_overview_merges_raw_and_aggregated(): void
    {
        // 3 raw views
        PageView::create(['page_id' => $this->page->id, 'visited_at' => now()]);
        PageView::create(['page_id' => $this->page->id, 'visited_at' => now()]);
        PageView::create(['page_id' => $this->page->id, 'visited_at' => now()]);

        // 10 aggregated views
        PageViewDaily::create([
            'page_id' => $this->page->id,
            'date' => now()->subDays(5)->toDateString(),
            'referrer' => null,
            'country' => null,
            'count' => 10,
        ]);

        $result = $this->service->getOverview($this->page, now()->subDays(30), now());

        $this->assertSame(13, $result['page_views']);
    }

    public function test_overview_respects_date_range(): void
    {
        PageView::create(['page_id' => $this->page->id, 'visited_at' => now()]);
        PageView::create(['page_id' => $this->page->id, 'visited_at' => now()->subDays(60)]);

        $result = $this->service->getOverview($this->page, now()->subDays(30), now());

        $this->assertSame(1, $result['page_views']);
    }

    public function test_overview_daily_breakdown_has_correct_structure(): void
    {
        PageView::create(['page_id' => $this->page->id, 'visited_at' => now()]);

        $result = $this->service->getOverview($this->page, now()->subDays(30), now());

        $this->assertNotEmpty($result['daily']);
        $day = $result['daily'][0];
        $this->assertArrayHasKey('date', $day);
        $this->assertArrayHasKey('views', $day);
        $this->assertArrayHasKey('clicks', $day);
    }

    public function test_overview_does_not_count_other_pages(): void
    {
        $otherPage = Page::factory()->create();

        PageView::create(['page_id' => $this->page->id, 'visited_at' => now()]);
        PageView::create(['page_id' => $otherPage->id, 'visited_at' => now()]);

        $result = $this->service->getOverview($this->page, now()->subDays(30), now());

        $this->assertSame(1, $result['page_views']);
    }

    // --- getClicksByLink ---

    public function test_clicks_by_link_returns_empty_for_no_links(): void
    {
        $result = $this->service->getClicksByLink($this->page, now()->subDays(30), now());

        $this->assertSame([], $result['links']);
    }

    public function test_clicks_by_link_counts_raw_clicks(): void
    {
        $link = Link::factory()->for($this->page)->create(['title' => 'Test Link']);

        LinkClick::create(['link_id' => $link->id, 'page_id' => $this->page->id, 'clicked_at' => now()]);
        LinkClick::create(['link_id' => $link->id, 'page_id' => $this->page->id, 'clicked_at' => now()]);

        $result = $this->service->getClicksByLink($this->page, now()->subDays(30), now());

        $this->assertCount(1, $result['links']);
        $this->assertSame(2, $result['links'][0]['clicks']);
        $this->assertSame('Test Link', $result['links'][0]['title']);
    }

    public function test_clicks_by_link_merges_raw_and_aggregated(): void
    {
        $link = Link::factory()->for($this->page)->create();

        LinkClick::create(['link_id' => $link->id, 'page_id' => $this->page->id, 'clicked_at' => now()]);

        LinkClickDaily::create([
            'link_id' => $link->id,
            'page_id' => $this->page->id,
            'date' => now()->subDays(5)->toDateString(),
            'count' => 7,
        ]);

        $result = $this->service->getClicksByLink($this->page, now()->subDays(30), now());

        $this->assertSame(8, $result['links'][0]['clicks']);
    }

    public function test_clicks_by_link_sorted_by_clicks_descending(): void
    {
        $link1 = Link::factory()->for($this->page)->create(['title' => 'Less Popular']);
        $link2 = Link::factory()->for($this->page)->create(['title' => 'Most Popular']);

        LinkClick::create(['link_id' => $link1->id, 'page_id' => $this->page->id, 'clicked_at' => now()]);
        LinkClick::create(['link_id' => $link2->id, 'page_id' => $this->page->id, 'clicked_at' => now()]);
        LinkClick::create(['link_id' => $link2->id, 'page_id' => $this->page->id, 'clicked_at' => now()]);

        $result = $this->service->getClicksByLink($this->page, now()->subDays(30), now());

        $this->assertSame('Most Popular', $result['links'][0]['title']);
        $this->assertSame('Less Popular', $result['links'][1]['title']);
    }

    // --- getTopReferrers ---

    public function test_referrers_returns_empty_for_no_data(): void
    {
        $result = $this->service->getTopReferrers($this->page, now()->subDays(30), now());

        $this->assertSame([], $result['referrers']);
    }

    public function test_referrers_counts_from_page_views(): void
    {
        PageView::create(['page_id' => $this->page->id, 'referrer' => 'twitter.com', 'visited_at' => now()]);
        PageView::create(['page_id' => $this->page->id, 'referrer' => 'twitter.com', 'visited_at' => now()]);
        PageView::create(['page_id' => $this->page->id, 'referrer' => 'twitter.com', 'visited_at' => now()]);

        $result = $this->service->getTopReferrers($this->page, now()->subDays(30), now());

        $this->assertCount(1, $result['referrers']);
        $this->assertSame('twitter.com', $result['referrers'][0]['referrer']);
        $this->assertSame(3, $result['referrers'][0]['count']);
    }

    public function test_referrers_sorted_by_count_descending(): void
    {
        PageView::create(['page_id' => $this->page->id, 'referrer' => 'google.com', 'visited_at' => now()]);
        PageView::create(['page_id' => $this->page->id, 'referrer' => 'twitter.com', 'visited_at' => now()]);
        PageView::create(['page_id' => $this->page->id, 'referrer' => 'twitter.com', 'visited_at' => now()]);

        $result = $this->service->getTopReferrers($this->page, now()->subDays(30), now());

        $this->assertSame('twitter.com', $result['referrers'][0]['referrer']);
        $this->assertSame('google.com', $result['referrers'][1]['referrer']);
    }

    public function test_referrers_excludes_null_referrers(): void
    {
        PageView::create(['page_id' => $this->page->id, 'referrer' => null, 'visited_at' => now()]);
        PageView::create(['page_id' => $this->page->id, 'referrer' => 'google.com', 'visited_at' => now()]);

        $result = $this->service->getTopReferrers($this->page, now()->subDays(30), now());

        $this->assertCount(1, $result['referrers']);
        $this->assertSame('google.com', $result['referrers'][0]['referrer']);
    }

    public function test_referrers_includes_aggregated_data(): void
    {
        PageViewDaily::create([
            'page_id' => $this->page->id,
            'date' => now()->subDays(10)->toDateString(),
            'referrer' => 'reddit.com',
            'country' => null,
            'count' => 25,
        ]);

        $result = $this->service->getTopReferrers($this->page, now()->subDays(30), now());

        $this->assertCount(1, $result['referrers']);
        $this->assertSame('reddit.com', $result['referrers'][0]['referrer']);
        $this->assertSame(25, $result['referrers'][0]['count']);
    }

    public function test_referrers_exclude_own_hosts_from_raw_views(): void
    {
        config(['app.url' => 'https://links.example.com', 'dashboard.origin' => 'https://dash.example.com']);
        $this->createPageViews('links.example.com', 50);
        $this->createPageViews('dash.example.com', 30);
        $this->createPageViews('google.com', 10);

        $result = $this->service->getTopReferrers($this->page, now()->subDays(30), now());

        $this->assertSame([['referrer' => 'google.com', 'count' => 10]], $result['referrers']);
    }

    public function test_referrers_exclude_own_hosts_from_aggregated_views(): void
    {
        config(['app.url' => 'https://links.example.com', 'dashboard.origin' => 'https://dash.example.com']);
        foreach (['links.example.com' => 50, 'dash.example.com' => 30, 'google.com' => 10] as $referrer => $count) {
            PageViewDaily::create([
                'page_id' => $this->page->id,
                'date' => now()->subDays(10)->toDateString(),
                'referrer' => $referrer,
                'country' => null,
                'count' => $count,
            ]);
        }

        $result = $this->service->getTopReferrers($this->page, now()->subDays(30), now());

        $this->assertSame([['referrer' => 'google.com', 'count' => 10]], $result['referrers']);
    }

    public function test_referrers_exclude_own_hosts_before_the_limit(): void
    {
        config(['app.url' => 'https://links.example.com', 'dashboard.origin' => null]);
        $this->createPageViews('links.example.com', 30);
        for ($i = 1; $i <= 22; $i++) {
            $this->createPageViews("site{$i}.example.org", 1);
        }

        $referrers = $this->service->getTopReferrers($this->page, now()->subDays(30), now())['referrers'];

        $this->assertCount(20, $referrers);
        $this->assertNotContains('links.example.com', array_column($referrers, 'referrer'));
    }

    public function test_referrers_exclude_only_the_app_host_without_dashboard_url(): void
    {
        config(['app.url' => 'https://links.example.com', 'dashboard.origin' => null]);
        $this->createPageViews('links.example.com', 5);
        $this->createPageViews('dash.example.com', 3);

        $result = $this->service->getTopReferrers($this->page, now()->subDays(30), now());

        $this->assertSame([['referrer' => 'dash.example.com', 'count' => 3]], $result['referrers']);
    }

    public function test_referrers_exclude_the_punycode_form_of_an_internationalized_app_host(): void
    {
        config(['app.url' => 'https://bücher.example', 'dashboard.origin' => null]);
        $this->createPageViews('xn--bcher-kva.example', 5);
        $this->createPageViews('google.com', 1);

        $result = $this->service->getTopReferrers($this->page, now()->subDays(30), now());

        $this->assertSame([['referrer' => 'google.com', 'count' => 1]], $result['referrers']);
    }

    public function test_referrer_filter_keeps_stored_rows(): void
    {
        config(['app.url' => 'https://links.example.com', 'dashboard.origin' => 'https://dash.example.com']);
        $this->createPageViews('links.example.com', 2);
        PageViewDaily::create([
            'page_id' => $this->page->id,
            'date' => now()->subDays(10)->toDateString(),
            'referrer' => 'dash.example.com',
            'country' => null,
            'count' => 4,
        ]);

        $this->service->getTopReferrers($this->page, now()->subDays(30), now());

        $this->assertSame(2, PageView::query()->where('referrer', 'links.example.com')->count());
        $this->assertSame(1, PageViewDaily::query()->where('referrer', 'dash.example.com')->count());
    }

    private function createPageViews(string $referrer, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            PageView::create(['page_id' => $this->page->id, 'referrer' => $referrer, 'visited_at' => now()]);
        }
    }

    // --- getCountryBreakdown ---

    public function test_countries_returns_empty_for_no_data(): void
    {
        $result = $this->service->getCountryBreakdown($this->page, now()->subDays(30), now());

        $this->assertSame([], $result['countries']);
    }

    public function test_countries_counts_from_page_views(): void
    {
        PageView::create(['page_id' => $this->page->id, 'country' => 'DE', 'visited_at' => now()]);
        PageView::create(['page_id' => $this->page->id, 'country' => 'DE', 'visited_at' => now()]);
        PageView::create(['page_id' => $this->page->id, 'country' => 'DE', 'visited_at' => now()]);

        $result = $this->service->getCountryBreakdown($this->page, now()->subDays(30), now());

        $this->assertCount(1, $result['countries']);
        $this->assertSame('DE', $result['countries'][0]['country']);
        $this->assertSame(3, $result['countries'][0]['count']);
    }

    public function test_countries_sorted_by_count_descending(): void
    {
        PageView::create(['page_id' => $this->page->id, 'country' => 'US', 'visited_at' => now()]);
        PageView::create(['page_id' => $this->page->id, 'country' => 'DE', 'visited_at' => now()]);
        PageView::create(['page_id' => $this->page->id, 'country' => 'DE', 'visited_at' => now()]);

        $result = $this->service->getCountryBreakdown($this->page, now()->subDays(30), now());

        $this->assertSame('DE', $result['countries'][0]['country']);
        $this->assertSame('US', $result['countries'][1]['country']);
    }

    public function test_countries_excludes_null_countries(): void
    {
        PageView::create(['page_id' => $this->page->id, 'country' => null, 'visited_at' => now()]);
        PageView::create(['page_id' => $this->page->id, 'country' => 'FR', 'visited_at' => now()]);

        $result = $this->service->getCountryBreakdown($this->page, now()->subDays(30), now());

        $this->assertCount(1, $result['countries']);
        $this->assertSame('FR', $result['countries'][0]['country']);
    }

    public function test_countries_includes_aggregated_data(): void
    {
        PageViewDaily::create([
            'page_id' => $this->page->id,
            'date' => now()->subDays(10)->toDateString(),
            'referrer' => null,
            'country' => 'GB',
            'count' => 42,
        ]);

        $result = $this->service->getCountryBreakdown($this->page, now()->subDays(30), now());

        $this->assertCount(1, $result['countries']);
        $this->assertSame('GB', $result['countries'][0]['country']);
        $this->assertSame(42, $result['countries'][0]['count']);
    }

    public function test_countries_still_count_views_from_own_hosts(): void
    {
        config(['app.url' => 'https://links.example.com', 'dashboard.origin' => 'https://dash.example.com']);
        PageView::create(['page_id' => $this->page->id, 'referrer' => 'links.example.com', 'country' => 'DE', 'visited_at' => now()]);
        PageView::create(['page_id' => $this->page->id, 'referrer' => 'dash.example.com', 'country' => 'DE', 'visited_at' => now()]);
        PageView::create(['page_id' => $this->page->id, 'referrer' => 'google.com', 'country' => 'FR', 'visited_at' => now()]);

        $result = $this->service->getCountryBreakdown($this->page, now()->subDays(30), now());

        $this->assertSame([['country' => 'DE', 'count' => 2], ['country' => 'FR', 'count' => 1]], $result['countries']);
    }

    public function test_overview_does_not_double_count_when_aggregation_finishes_between_reads(): void
    {
        PageView::create(['page_id' => $this->page->id, 'visited_at' => now()->subDay()]);
        $aggregateAfterRead = true;
        DB::listen(function ($query) use (&$aggregateAfterRead): void {
            if ($aggregateAfterRead && str_starts_with($query->sql, 'select') && str_contains($query->sql, '"page_views"')) {
                $aggregateAfterRead = false;
                Artisan::call('analytics:aggregate');
            }
        });

        $result = $this->service->getOverview($this->page, now()->subDays(30), now());

        $this->assertFalse($aggregateAfterRead);
        $this->assertSame(1, $result['page_views']);
        $this->assertSame(1, array_sum(array_column($result['daily'], 'views')));
        $this->assertSame(0, PageView::count());
        $this->assertSame(1, (int) PageViewDaily::sum('count'));
    }
}
