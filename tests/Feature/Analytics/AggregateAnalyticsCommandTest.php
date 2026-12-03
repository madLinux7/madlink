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
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class AggregateAnalyticsCommandTest extends TestCase
{
    use RefreshDatabase;

    private Page $page;

    private Link $link;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create();
        $this->page = Page::factory()->create();
        $this->link = Link::factory()->for($this->page)->create();
    }

    public function test_command_succeeds_with_no_data(): void
    {
        $this->artisan('analytics:aggregate')
            ->assertSuccessful();
    }

    public function test_aggregates_page_views_before_today(): void
    {
        // Create views from yesterday
        PageView::create([
            'page_id' => $this->page->id,
            'referrer' => 'google.com',
            'country' => 'DE',
            'visited_at' => now()->subDay(),
        ]);
        PageView::create([
            'page_id' => $this->page->id,
            'referrer' => 'google.com',
            'country' => 'DE',
            'visited_at' => now()->subDay(),
        ]);
        PageView::create([
            'page_id' => $this->page->id,
            'referrer' => null,
            'country' => 'US',
            'visited_at' => now()->subDay(),
        ]);

        $this->artisan('analytics:aggregate')
            ->assertSuccessful();

        // Should have 2 daily groups: (google.com, DE) and (null, US)
        $this->assertSame(2, PageViewDaily::count());

        $deViews = PageViewDaily::query()->where('country', 'DE')->first();
        $this->assertSame(2, $deViews?->count);
        $this->assertSame('google.com', $deViews->referrer);

        $usViews = PageViewDaily::query()->where('country', 'US')->first();
        $this->assertSame(1, $usViews?->count);
    }

    public function test_does_not_aggregate_todays_views(): void
    {
        PageView::create(['page_id' => $this->page->id, 'visited_at' => now()]);

        $this->artisan('analytics:aggregate')
            ->assertSuccessful();

        // Today's views should remain as raw events
        $this->assertSame(1, PageView::count());
        $this->assertSame(0, PageViewDaily::count());
    }

    public function test_aggregates_link_clicks_before_today(): void
    {
        LinkClick::create([
            'link_id' => $this->link->id,
            'page_id' => $this->page->id,
            'clicked_at' => now()->subDays(2),
        ]);
        LinkClick::create([
            'link_id' => $this->link->id,
            'page_id' => $this->page->id,
            'clicked_at' => now()->subDays(2),
        ]);

        $this->artisan('analytics:aggregate')
            ->assertSuccessful();

        $this->assertSame(1, LinkClickDaily::count());
        $daily = LinkClickDaily::first();
        $this->assertSame(2, $daily->count);
        $this->assertSame($this->link->id, $daily->link_id);
    }

    public function test_idempotent_aggregation(): void
    {
        PageView::create(['page_id' => $this->page->id, 'country' => 'DE', 'visited_at' => now()->subDay()]);
        PageView::create(['page_id' => $this->page->id, 'country' => 'DE', 'visited_at' => now()->subDay()]);

        // Run twice
        $this->artisan('analytics:aggregate')->assertSuccessful();
        $this->artisan('analytics:aggregate')->assertSuccessful();

        // Count should still be 2, not 4
        $daily = PageViewDaily::query()->where('country', 'DE')->first();
        $this->assertSame(2, $daily?->count);
    }

    public function test_purges_raw_data_after_aggregation(): void
    {
        // Create raw data from different days (all before today)
        PageView::create(['page_id' => $this->page->id, 'visited_at' => now()->subDays(40)]);
        PageView::create(['page_id' => $this->page->id, 'visited_at' => now()->subDays(5)]);
        PageView::create(['page_id' => $this->page->id, 'visited_at' => now()]); // today

        LinkClick::create([
            'link_id' => $this->link->id,
            'page_id' => $this->page->id,
            'clicked_at' => now()->subDays(40),
        ]);
        LinkClick::create([
            'link_id' => $this->link->id,
            'page_id' => $this->page->id,
            'clicked_at' => now(), // today
        ]);

        $this->artisan('analytics:aggregate', ['--retention' => 30])
            ->assertSuccessful();

        // All pre-today raw events are aggregated and deleted; today's remain
        $this->assertSame(1, PageView::count());
        $this->assertSame(1, LinkClick::count());
        // Aggregated data should exist
        $this->assertSame(2, PageViewDaily::count());
        $this->assertSame(1, LinkClickDaily::count());
    }

    public function test_purge_does_not_affect_daily_tables(): void
    {
        // Create old aggregated data
        PageViewDaily::create([
            'page_id' => $this->page->id,
            'date' => now()->subDays(60)->toDateString(),
            'referrer' => null,
            'country' => 'DE',
            'count' => 100,
        ]);

        $this->artisan('analytics:aggregate', ['--retention' => 30])
            ->assertSuccessful();

        // Daily data should NOT be purged
        $this->assertSame(1, PageViewDaily::count());
        $this->assertSame(100, PageViewDaily::first()->count);
    }

    public function test_aggregation_preserves_total_count(): void
    {
        // Create 10 page views across 3 days
        for ($i = 0; $i < 4; $i++) {
            PageView::create(['page_id' => $this->page->id, 'country' => 'DE', 'visited_at' => now()->subDays(3)]);
        }
        for ($i = 0; $i < 3; $i++) {
            PageView::create(['page_id' => $this->page->id, 'country' => 'DE', 'visited_at' => now()->subDays(2)]);
        }
        for ($i = 0; $i < 3; $i++) {
            PageView::create(['page_id' => $this->page->id, 'country' => 'DE', 'visited_at' => now()]);
        }

        $this->artisan('analytics:aggregate')
            ->assertSuccessful();

        // Today's raw events stay, older ones are aggregated and deleted
        $rawCount = PageView::count();
        $dailySum = (int) PageViewDaily::sum('count');

        // 3 raw (today) + 7 aggregated (4 from 3 days ago + 3 from 2 days ago)
        $this->assertSame(3, $rawCount);
        $this->assertSame(7, $dailySum);
        $this->assertSame(10, $rawCount + $dailySum);
    }

    public function test_custom_retention_option(): void
    {
        PageView::create(['page_id' => $this->page->id, 'visited_at' => now()->subDays(10)]);

        // 5-day retention should purge the 10-day-old event
        $this->artisan('analytics:aggregate', ['--retention' => 5])
            ->assertSuccessful();

        // Raw event should be purged (older than 5 days)
        $this->assertSame(0, PageView::count());
        // But aggregated data should exist
        $this->assertSame(1, PageViewDaily::count());
    }

    public function test_late_clicks_increment_existing_groups_without_replacing_counts(): void
    {
        $attributes = ['page_id' => $this->page->id, 'link_id' => $this->link->id, 'clicked_at' => now()->subDay(), 'utm_source' => 'mail'];
        LinkClick::create($attributes);
        $this->artisan('analytics:aggregate')->assertSuccessful();
        $id = LinkClickDaily::sole()->id;
        LinkClick::create($attributes);
        $this->artisan('analytics:aggregate')->assertSuccessful();
        $this->assertSame($id, LinkClickDaily::sole()->id);
        $this->assertSame(2, LinkClickDaily::sole()->count);
        $this->assertSame(0, LinkClick::count());
    }
}
