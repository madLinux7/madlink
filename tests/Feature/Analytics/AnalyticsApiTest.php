<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Models\Link;
use App\Models\LinkClick;
use App\Models\Page;
use App\Models\PageView;
use App\Models\User;
use Override;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class AnalyticsApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Page $page;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->superadmin()->create();
        $this->page = Page::factory()->create();
    }

    // --- Authentication ---

    public function test_analytics_endpoints_require_authentication(): void
    {
        $endpoints = [
            '/api/v1/pages/{$this->page->slug}/analytics/overview',
            '/api/v1/pages/{$this->page->slug}/analytics/clicks',
            '/api/v1/pages/{$this->page->slug}/analytics/referrers',
            '/api/v1/pages/{$this->page->slug}/analytics/countries',
        ];

        foreach ($endpoints as $endpoint) {
            $response = $this->getJson($endpoint);
            $response->assertUnauthorized();
        }
    }

    // --- Overview ---

    public function test_overview_returns_json_envelope(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson("/api/v1/pages/{$this->page->slug}/analytics/overview");

        $response
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'page_views',
                    'link_clicks',
                    'period' => ['from', 'to'],
                    'daily',
                ],
                'message',
                'errors',
            ]);
    }

    public function test_overview_returns_correct_counts(): void
    {
        PageView::create(['page_id' => $this->page->id, 'visited_at' => now()]);
        PageView::create(['page_id' => $this->page->id, 'visited_at' => now()]);

        $link = Link::factory()->for($this->page)->create();
        LinkClick::create(['link_id' => $link->id, 'page_id' => $this->page->id, 'clicked_at' => now()]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/v1/pages/{$this->page->slug}/analytics/overview");

        $response
            ->assertOk()
            ->assertJsonPath('data.page_views', 2)
            ->assertJsonPath('data.link_clicks', 1);
    }

    public function test_overview_accepts_date_range(): void
    {
        $from = now()->subDays(7)->toDateString();
        $to = now()->toDateString();

        $response = $this->actingAs($this->user)
            ->getJson("/api/v1/pages/{$this->page->slug}/analytics/overview?from={$from}&to={$to}");

        $response
            ->assertOk()
            ->assertJsonPath('data.period.from', $from)
            ->assertJsonPath('data.period.to', $to);
    }

    public function test_overview_validates_date_format(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson("/api/v1/pages/{$this->page->slug}/analytics/overview?from=invalid-date");

        $response->assertUnprocessable();
    }

    // --- Clicks ---

    public function test_clicks_returns_per_link_stats(): void
    {
        $link = Link::factory()->for($this->page)->create(['title' => 'My Link']);

        LinkClick::create(['link_id' => $link->id, 'page_id' => $this->page->id, 'clicked_at' => now()]);
        LinkClick::create(['link_id' => $link->id, 'page_id' => $this->page->id, 'clicked_at' => now()]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/v1/pages/{$this->page->slug}/analytics/clicks");

        $response
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'links' => [
                        '*' => ['link_id', 'title', 'url', 'clicks'],
                    ],
                ],
            ]);

        $links = $response->json('data.links');
        $this->assertCount(1, $links);
        $this->assertSame(2, $links[0]['clicks']);
    }

    public function test_clicks_returns_empty_for_no_links(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson("/api/v1/pages/{$this->page->slug}/analytics/clicks");

        $response->assertOk()
            ->assertJsonPath('data.links', []);
    }

    // --- Referrers ---

    public function test_referrers_returns_top_referrers(): void
    {
        PageView::create(['page_id' => $this->page->id, 'referrer' => 'google.com', 'visited_at' => now()]);
        PageView::create(['page_id' => $this->page->id, 'referrer' => 'google.com', 'visited_at' => now()]);
        PageView::create(['page_id' => $this->page->id, 'referrer' => 'twitter.com', 'visited_at' => now()]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/v1/pages/{$this->page->slug}/analytics/referrers");

        $response
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'referrers' => [
                        '*' => ['referrer', 'count'],
                    ],
                ],
            ]);

        $referrers = $response->json('data.referrers');
        $this->assertCount(2, $referrers);
        // Sorted by count descending
        $this->assertSame('google.com', $referrers[0]['referrer']);
    }

    public function test_referrers_leave_out_own_hosts(): void
    {
        config(['app.url' => 'https://links.example.com', 'dashboard.origin' => 'https://dash.example.com']);
        foreach (['links.example.com', 'dash.example.com', 'google.com'] as $referrer) {
            PageView::create(['page_id' => $this->page->id, 'referrer' => $referrer, 'visited_at' => now()]);
        }

        $response = $this->actingAs($this->user)
            ->getJson("/api/v1/pages/{$this->page->slug}/analytics/referrers");

        $response->assertOk()
            ->assertJsonPath('data.referrers', [['referrer' => 'google.com', 'count' => 1]]);
    }

    // --- Countries ---

    public function test_countries_returns_geo_breakdown(): void
    {
        PageView::create(['page_id' => $this->page->id, 'country' => 'DE', 'visited_at' => now()]);
        PageView::create(['page_id' => $this->page->id, 'country' => 'DE', 'visited_at' => now()]);
        PageView::create(['page_id' => $this->page->id, 'country' => 'US', 'visited_at' => now()]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/v1/pages/{$this->page->slug}/analytics/countries");

        $response
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'countries' => [
                        '*' => ['country', 'count'],
                    ],
                ],
            ]);

        $countries = $response->json('data.countries');
        $this->assertCount(2, $countries);
        $this->assertSame('DE', $countries[0]['country']);
    }

    public function test_countries_returns_empty_when_no_data(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson("/api/v1/pages/{$this->page->slug}/analytics/countries");

        $response->assertOk()
            ->assertJsonPath('data.countries', []);
    }
}
