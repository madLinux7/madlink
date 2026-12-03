<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Models\Page;
use App\Models\PageView;
use App\Models\PageViewDaily;
use App\Models\PageViewEuAttributionReceipt;
use App\Services\PageViewEuAttributionService;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class PageViewEuAttributionTest extends TestCase
{
    use RefreshDatabase;

    public function test_visit_is_attributed_once_before_aggregation(): void
    {
        $page = Page::factory()->create();
        $service = app(PageViewEuAttributionService::class);
        $token = $service->record($page, ['visited_at' => now(), 'referrer' => 'full.example.org', 'country' => 'DE'], ['utm_source' => 'newsletter']);
        $view = PageView::sole();
        $this->assertNull($view->utm_source);
        $this->assertTrue($service->attribute($page, $token, ['utm_source' => 'newsletter']));
        $this->assertFalse($service->attribute($page, $token, ['utm_source' => 'newsletter']));
        $this->assertSame('newsletter', $view->fresh()->utm_source);
        $this->assertSame(1, PageView::count());
        $this->assertSame(0, PageViewEuAttributionReceipt::count());
    }

    public function test_attribution_after_aggregation_preserves_dimensions_and_late_events(): void
    {
        $page = Page::factory()->create();
        $service = app(PageViewEuAttributionService::class);
        $dimensions = ['visited_at' => now()->subDay(), 'referrer' => 'full.example.org', 'country' => 'DE'];
        $token = $service->record($page, $dimensions, ['utm_campaign' => 'launch']);
        $second = $service->record($page, $dimensions, ['utm_campaign' => 'launch']);
        $this->artisan('analytics:aggregate')->assertSuccessful();
        $this->assertSame(2, PageViewDaily::sole()->count);
        $this->assertTrue($service->attribute($page, $token, ['utm_campaign' => 'launch']));
        $this->assertSame(2, (int) PageViewDaily::sum('count'));
        $target = PageViewDaily::where('utm_campaign', 'launch')->sole();
        $this->assertSame('full.example.org', $target->referrer);
        $this->assertSame('DE', $target->country);
        $this->assertSame(1, $target->count);
        $this->assertTrue($service->attribute($page, $second, ['utm_campaign' => 'launch']));
        PageView::create(['page_id' => $page->id, ...$dimensions]);
        $this->artisan('analytics:aggregate')->assertSuccessful();
        $this->artisan('analytics:aggregate')->assertSuccessful();
        $this->assertSame(3, (int) PageViewDaily::sum('count'));
        $this->assertSame(2, $target->fresh()->count);
        $this->assertSame(2, PageViewDaily::count());
    }

    public function test_tampering_and_foreign_page_leave_all_records_unchanged(): void
    {
        $page = Page::factory()->create();
        $otherPage = Page::factory()->create();
        $service = app(PageViewEuAttributionService::class);
        $token = $service->record($page, ['visited_at' => now()->subDay(), 'country' => 'DE'], ['utm_source' => 'original']);
        $service->record($otherPage, ['visited_at' => now()->subDays(3), 'country' => 'US'], ['utm_campaign' => 'unrelated']);
        foreach ([false, true] as $aggregated) {
            if ($aggregated) {
                $this->artisan('analytics:aggregate')->assertSuccessful();
            }
            $before = $this->snapshot();
            $this->assertFalse($service->attribute($page, $token.'x', ['utm_source' => 'original']));
            $this->assertFalse($service->attribute($page, $token, ['utm_source' => 'changed']));
            $this->assertFalse($service->attribute($otherPage, $token, ['utm_source' => 'original']));
            $this->assertSame($before, $this->snapshot());
        }
        $this->assertTrue($service->attribute($page, $token, ['utm_source' => 'original']));
    }

    public function test_public_endpoint_rejects_extra_controls_without_mutating_receipts(): void
    {
        $page = Page::factory()->create(['is_published' => true]);
        $service = app(PageViewEuAttributionService::class);
        $token = $service->record($page, ['visited_at' => now()], ['utm_source' => 'original']);
        $payload = ['token' => $token, 'statistics_consent' => true, 'information_version' => 1, 'utm_source' => 'original'];
        $before = $this->snapshot();
        foreach (['page_id', 'source_id', 'target_id', 'count', 'visited_at', 'referrer', 'country'] as $field) {
            $this->post('/analytics/'.$page->id.'/eu-attribute', [...$payload, $field => null])
                ->assertUnprocessable()->assertHeaderMissing('Set-Cookie');
            $this->assertSame($before, $this->snapshot());
        }
        foreach ([['statistics_consent' => false], ['information_version' => 2], ['token' => 'invalid']] as $override) {
            $this->post('/analytics/'.$page->id.'/eu-attribute', array_replace($payload, $override))
                ->assertUnprocessable()->assertHeaderMissing('Set-Cookie');
            $this->assertSame($before, $this->snapshot());
        }
        $this->post('/analytics/'.$page->id.'/eu-attribute', $payload)->assertNoContent()->assertHeaderMissing('Set-Cookie');
        $after = $this->snapshot();
        $this->post('/analytics/'.$page->id.'/eu-attribute', $payload)->assertNoContent()->assertHeaderMissing('Set-Cookie');
        $this->assertSame($after, $this->snapshot());
    }

    public function test_failure_during_aggregate_transfer_rolls_back_and_retry_consumes_once(): void
    {
        $page = Page::factory()->create();
        $service = app(PageViewEuAttributionService::class);
        $token = $service->record($page, ['visited_at' => now()->subDay()], ['utm_campaign' => 'launch']);
        $this->artisan('analytics:aggregate')->assertSuccessful();
        $before = $this->snapshot();
        $fail = true;
        DB::listen(function ($query) use (&$fail): void {
            if ($fail && str_contains($query->sql, 'update "page_view_daily" set "count" = "count" +')) {
                $fail = false;
                throw new \RuntimeException('Injected write failure');
            }
        });
        try {
            $service->attribute($page, $token, ['utm_campaign' => 'launch']);
            $this->fail('The injected failure did not occur.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Injected write failure', $exception->getMessage());
        }
        $this->assertSame($before, $this->snapshot());
        $this->assertTrue($service->attribute($page, $token, ['utm_campaign' => 'launch']));
        $this->assertSame(1, (int) PageViewDaily::sum('count'));
        $this->assertFalse($service->attribute($page, $token, ['utm_campaign' => 'launch']));
    }

    public function test_retention_and_page_deletion_remove_open_receipts_without_recreation(): void
    {
        $service = app(PageViewEuAttributionService::class);
        foreach ([false, true] as $aggregated) {
            $page = Page::factory()->create();
            $token = $service->record($page, ['visited_at' => now()->subDays(60)], ['utm_source' => 'old']);
            if ($aggregated) {
                $this->artisan('analytics:aggregate')->assertSuccessful();
            }
            $page->update(['theme' => 'removed-theme']);
            config(['madlink.analytics_retention_days' => null]);
            $this->artisan('analytics:prune')->assertSuccessful();
            $this->assertSame(1, PageViewEuAttributionReceipt::where('page_id', $page->id)->count());
            config(['madlink.analytics_retention_days' => 30]);
            $this->artisan('analytics:prune')->assertSuccessful();
            $this->assertSame(0, PageViewEuAttributionReceipt::where('page_id', $page->id)->count());
            $this->assertFalse($service->attribute($page, $token, ['utm_source' => 'old']));
        }
        $page = Page::factory()->create();
        $token = $service->record($page, ['visited_at' => now()], ['utm_source' => 'deleted']);
        $page->delete();
        $this->assertFalse($service->attribute($page, $token, ['utm_source' => 'deleted']));
        $this->assertSame(0, PageViewEuAttributionReceipt::count());
        $this->assertSame(0, PageView::count());
        $this->assertSame(0, PageViewDaily::count());
    }

    public function test_all_five_values_are_bound_exactly_and_stored_as_valid_utf8(): void
    {
        $page = Page::factory()->create();
        $service = app(PageViewEuAttributionService::class);
        $utms = ['utm_source' => str_repeat('ä', 130), 'utm_medium' => 'email', 'utm_campaign' => 'launch', 'utm_term' => 'term', 'utm_content' => 'content'];
        $token = $service->record($page, ['visited_at' => now()->subDay(), 'referrer' => 'sub.host.test', 'country' => 'FR'], $utms);
        $this->artisan('analytics:aggregate')->assertSuccessful();
        $before = $this->snapshot();
        $this->assertFalse($service->attribute($page, $token, [...$utms, 'utm_source' => $utms['utm_source'].'x']));
        $this->assertSame($before, $this->snapshot());
        $this->assertTrue($service->attribute($page, $token, $utms));
        $daily = PageViewDaily::sole();
        $this->assertSame(str_repeat('ä', 127), $daily->utm_source);
        foreach (['utm_medium', 'utm_campaign', 'utm_term', 'utm_content'] as $field) {
            $this->assertSame($utms[$field], $daily->{$field});
        }
        $this->assertSame(1, $daily->count);
    }

    public function test_unavailable_pages_do_not_consume_receipts_or_set_cookies(): void
    {
        $page = Page::factory()->create(['is_published' => false]);
        $token = app(PageViewEuAttributionService::class)->record($page, ['visited_at' => now()], ['utm_source' => 'original']);
        $payload = ['token' => $token, 'statistics_consent' => true, 'information_version' => 1, 'utm_source' => 'original'];
        $before = $this->snapshot();
        foreach ([$page->id, 'missing'] as $id) {
            $this->post('/analytics/'.$id.'/eu-attribute', $payload)
                ->assertNotFound()->assertHeaderMissing('Set-Cookie');
            $this->assertSame($before, $this->snapshot());
        }
    }

    private function snapshot(): array
    {
        return [PageView::orderBy('id')->get()->toArray(), PageViewDaily::orderBy('id')->get()->toArray(), PageViewEuAttributionReceipt::orderBy('id')->get()->toArray()];
    }
}
