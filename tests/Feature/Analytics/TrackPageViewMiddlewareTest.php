<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Models\Link;
use App\Models\Page;
use App\Models\PageView;
use App\Models\User;
use App\Services\PageViewEuAttributionService;
use Illuminate\Support\Facades\DB;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class TrackPageViewMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    private Page $page;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create();
        $this->page = Page::factory()->create(['slug' => 'testpage']);
    }

    public function test_visiting_public_page_creates_page_view(): void
    {
        $this->assertDatabaseCount('page_views', 0);

        $this->get('/'.$this->page->slug);

        $this->assertDatabaseCount('page_views', 1);
        $this->assertDatabaseHas('page_views', [
            'page_id' => $this->page->id,
        ]);
    }

    public function test_page_view_records_referrer_domain(): void
    {
        $this->get('/'.$this->page->slug, [
            'referer' => 'https://twitter.com/user/status/123',
        ]);

        $pageView = PageView::first();
        $this->assertSame('twitter.com', $pageView->referrer);
    }

    public function test_page_view_stores_an_ascii_host_for_a_referrer_with_invalid_bytes(): void
    {
        $this->get('/'.$this->page->slug, ['referer' => "https://caf\xe9\xff.example/"]);

        $referrer = PageView::first()->referrer;
        $this->assertNotNull($referrer);
        $this->assertTrue(mb_check_encoding($referrer, 'ASCII'));
        $this->assertNotFalse(json_encode($referrer));
    }

    public function test_page_view_stores_null_referrer_when_it_is_not_a_url(): void
    {
        $this->get('/'.$this->page->slug, ['referer' => 'not a url']);

        $this->assertNull(PageView::first()->referrer);
    }

    public function test_page_view_stores_null_referrer_when_the_host_exceeds_the_column(): void
    {
        $this->get('/'.$this->page->slug, ['referer' => 'https://'.str_repeat('a.', 130).'example/']);

        $this->assertNull(PageView::first()->referrer);
    }

    public function test_page_view_stores_null_referrer_when_missing(): void
    {
        $this->get('/'.$this->page->slug);

        $pageView = PageView::first();
        $this->assertNull($pageView->referrer);
    }

    public function test_page_view_records_visited_at_timestamp(): void
    {
        $this->get('/'.$this->page->slug);

        $pageView = PageView::first();
        $this->assertNotNull($pageView->visited_at);
    }

    public function test_no_page_view_for_unpublished_page(): void
    {
        $this->page->update(['is_published' => false]);

        $this->get('/'.$this->page->slug);

        // 404 response — middleware should not track
        $this->assertDatabaseCount('page_views', 0);
    }

    public function test_no_page_view_for_nonexistent_slug(): void
    {
        $this->get('/nonexistent-slug-12345');

        $this->assertDatabaseCount('page_views', 0);
    }

    public function test_multiple_visits_create_multiple_records(): void
    {
        $this->get('/'.$this->page->slug);
        $this->get('/'.$this->page->slug);
        $this->get('/'.$this->page->slug);

        $this->assertDatabaseCount('page_views', 3);
    }

    public function test_preview_route_does_not_track_views(): void
    {
        $superadmin = User::factory()->superadmin()->create();

        $this->actingAs($superadmin)
            ->get("/preview/{$this->page->slug}");

        $this->assertDatabaseCount('page_views', 0);
    }

    public function test_strict_mode_issues_receipt_without_storing_or_forwarding_utms(): void
    {
        DB::table('global_settings')->updateOrInsert(
            ['key' => 'strict_eu_compliance_mode'], ['value' => 'true'],
        );
        $this->page->update(['forward_utms' => true]);
        Link::factory()->for($this->page)->create(['url' => 'https://example.com/base?existing=yes']);

        $response = $this->get('/'.$this->page->slug.'?utm_source=newsletter');

        $response->assertOk()->assertHeaderMissing('Set-Cookie')
            ->assertSee('data-marketing-token', false)
            ->assertSee('/analytics/'.$this->page->id.'/eu-attribute', false)
            ->assertDontSee('https://example.com/base?existing=yes&amp;utm_source=newsletter', false);
        $this->assertDatabaseCount('page_views', 1);
        $this->assertNull(PageView::first()->utm_source);
        $this->assertDatabaseCount('page_view_eu_attribution_receipts', 1);
    }

    public function test_strict_mode_without_utms_exposes_preferences_without_a_receipt(): void
    {
        DB::table('global_settings')->updateOrInsert(
            ['key' => 'strict_eu_compliance_mode'], ['value' => 'true'],
        );

        $this->get('/'.$this->page->slug)->assertOk()->assertHeaderMissing('Set-Cookie')
            ->assertSee('data-marketing-preferences', false);
        $this->assertDatabaseCount('page_views', 1);
        $this->assertDatabaseCount('page_view_eu_attribution_receipts', 0);
    }

    #[DataProvider('complianceModes')]
    public function test_invalid_utf8_utms_are_ignored_on_public_pages(string $strict): void
    {
        DB::table('global_settings')->updateOrInsert(['key' => 'strict_eu_compliance_mode'], ['value' => $strict]);
        $this->get('/'.$this->page->slug.'?utm_source=%FF')
            ->assertOk()->assertHeaderMissing('Set-Cookie')->assertDontSee('data-marketing-token', false);
        $this->assertDatabaseCount('page_views', 1);
        $this->assertNull(PageView::first()->utm_source);
        $this->assertDatabaseCount('page_view_eu_attribution_receipts', 0);
    }

    #[DataProvider('complianceModes')]
    public function test_link_redirect_ignores_invalid_utf8_utms(string $strict): void
    {
        DB::table('global_settings')->updateOrInsert(['key' => 'strict_eu_compliance_mode'], ['value' => $strict]);
        $link = Link::factory()->for($this->page)->create(['url' => 'https://example.com']);
        $this->get('/go/'.$link->id.'?utm_source=%FF')
            ->assertRedirect('https://example.com')->assertHeaderMissing('Set-Cookie');
        $this->assertDatabaseCount('link_clicks', 1);
    }

    public static function complianceModes(): iterable
    {
        yield 'standard' => ['false'];
        yield 'strict' => ['true'];
    }

    #[DataProvider('complianceModes')]
    public function test_valid_utms_survive_alongside_invalid_utms(string $strict): void
    {
        DB::table('global_settings')->updateOrInsert(['key' => 'strict_eu_compliance_mode'], ['value' => $strict]);
        $this->page->update(['forward_utms' => true]);
        Link::factory()->for($this->page)->create(['url' => 'https://example.com']);
        $campaign = str_repeat('a', 260);
        $response = $this->get('/'.$this->page->slug.'?utm_source=%FF&utm_campaign='.$campaign)
            ->assertOk()->assertHeaderMissing('Set-Cookie')->assertSee($campaign);

        $view = PageView::sole();
        $this->assertNull($view->utm_source);
        if ($strict === 'true') {
            $this->assertSame(1, preg_match('/data-marketing-token="([^"]+)"/', $response->getContent(), $matches));
            $service = app(PageViewEuAttributionService::class);
            $this->assertFalse($service->attribute($this->page, $matches[1], ['utm_campaign' => substr($campaign, 0, 255)]));
            $this->post('/analytics/'.$this->page->id.'/eu-attribute', [
                'token' => $matches[1], 'statistics_consent' => true, 'information_version' => 1, 'utm_campaign' => $campaign,
            ])->assertNoContent()->assertHeaderMissing('Set-Cookie');
            $view->refresh();
        } else {
            $response->assertSee('https://example.com?utm_campaign='.$campaign, false);
        }
        $this->assertSame(substr($campaign, 0, 255), $view->utm_campaign);
    }

    #[DataProvider('complianceModes')]
    public function test_redirect_keeps_valid_utms_when_another_is_invalid(string $strict): void
    {
        DB::table('global_settings')->updateOrInsert(['key' => 'strict_eu_compliance_mode'], ['value' => $strict]);
        $this->page->update(['forward_utms' => true]);
        $link = Link::factory()->for($this->page)->create(['url' => 'https://example.com']);
        $response = $this->get('/go/'.$link->id.'?utm_source=%FF&utm_campaign=launch')->assertHeaderMissing('Set-Cookie');
        if ($strict === 'true') {
            $response->assertOk()->assertSee('launch')->assertDontSee('utm_source');
            $this->assertDatabaseCount('link_clicks', 0);
        } else {
            $response->assertRedirect('https://example.com?utm_campaign=launch');
            $this->assertDatabaseHas('link_clicks', ['utm_source' => null, 'utm_campaign' => 'launch']);
        }
    }
}
