<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Models\Link;
use App\Models\LinkClickDaily;
use App\Models\Page;
use App\Models\PageView;
use App\Models\PageViewDaily;
use App\Models\User;
use Carbon\Carbon;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class PruneAnalyticsTest extends TestCase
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

    public function test_prunes_old_daily_aggregates(): void
    {
        config(['madlink.analytics_retention_days' => 30]);
        $oldDate = Carbon::now()->subDays(60)->toDateString();
        PageViewDaily::create([
            'page_id' => $this->page->id,
            'date' => $oldDate,
            'count' => 1,
        ]);
        LinkClickDaily::create([
            'link_id' => $this->link->id,
            'page_id' => $this->page->id,
            'date' => $oldDate,
            'count' => 1,
        ]);

        $this->artisan('analytics:prune')->assertSuccessful();

        $this->assertSame(0, PageViewDaily::count());
        $this->assertSame(0, LinkClickDaily::count());
    }

    public function test_keeps_recent_aggregates(): void
    {
        config(['madlink.analytics_retention_days' => 400]);
        $recentDate = Carbon::now()->subDays(10)->toDateString();
        PageViewDaily::create([
            'page_id' => $this->page->id,
            'date' => $recentDate,
            'count' => 1,
        ]);

        $this->artisan('analytics:prune')->assertSuccessful();

        $this->assertSame(1, PageViewDaily::count());
    }

    public function test_disabled_when_retention_null(): void
    {
        config(['madlink.analytics_retention_days' => null]);

        $this
            ->artisan('analytics:prune')
            ->assertSuccessful()
            ->expectsOutput('Analytics pruning disabled (analytics_retention_days is null).');

        $oldDate = Carbon::now()->subDays(600)->toDateString();
        PageViewDaily::create([
            'page_id' => $this->page->id,
            'date' => $oldDate,
            'count' => 1,
        ]);

        $this->artisan('analytics:prune')->assertSuccessful();
        $this->assertSame(1, PageViewDaily::count());
    }

    public function test_purges_stray_raw_events(): void
    {
        config(['madlink.analytics_retention_days' => 7]);
        PageView::create([
            'page_id' => $this->page->id,
            'visited_at' => Carbon::now()->subDays(30),
        ]);

        $this->artisan('analytics:prune')->assertSuccessful();

        $this->assertSame(0, PageView::count());
    }
}
