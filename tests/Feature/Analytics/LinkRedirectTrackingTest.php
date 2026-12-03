<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Models\Link;
use App\Models\LinkClick;
use App\Models\Page;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class LinkRedirectTrackingTest extends TestCase
{
    use RefreshDatabase;

    private Link $link;

    private Page $page;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create();
        $this->page = Page::factory()->create();
        $this->link = Link::factory()->for($this->page)->create([
            'url' => 'https://example.com/target',
        ]);
    }

    public function test_redirect_creates_link_click(): void
    {
        $this->assertDatabaseCount('link_clicks', 0);

        $this->get('/go/'.$this->link->id);

        $this->assertDatabaseCount('link_clicks', 1);
        $this->assertDatabaseHas('link_clicks', [
            'link_id' => $this->link->id,
            'page_id' => $this->page->id,
        ]);
    }

    public function test_redirect_returns_302_to_target_url(): void
    {
        $response = $this->get('/go/'.$this->link->id);

        $response->assertRedirect('https://example.com/target')->assertHeaderMissing('Set-Cookie');
    }

    public function test_redirect_records_clicked_at_timestamp(): void
    {
        $this->get('/go/'.$this->link->id);

        $click = LinkClick::first();
        $this->assertNotNull($click->clicked_at);
    }

    #[DataProvider('requestMethods')]
    public function test_nonexistent_link_returns_404_without_recording_a_click(string $method): void
    {
        $response = $this->{$method}('/go/nonexistent-link-id');

        $response->assertNotFound()->assertHeaderMissing('Location')->assertHeaderMissing('Set-Cookie');
        $this->assertDatabaseCount('link_clicks', 0);
    }

    public static function requestMethods(): iterable
    {
        yield 'redirect' => ['get'];
        yield 'beacon' => ['post'];
    }

    public static function unavailableLinks(): iterable
    {
        foreach (['get', 'post'] as $method) {
            yield $method.' unpublished page' => [$method, ['is_published' => false], []];
            yield $method.' hidden link' => [$method, [], ['is_visible' => false]];
            yield $method.' future link' => [$method, [], ['schedule_start' => '2026-11-02 12:00:01']];
            yield $method.' expired link' => [$method, [], ['schedule_end' => '2026-11-02 11:59:59']];
        }
    }

    #[DataProvider('unavailableLinks')]
    public function test_nonpublic_link_returns_404_without_disclosing_its_current_target_or_recording_a_click(
        string $method,
        array $pageAttributes,
        array $linkAttributes,
    ): void {
        $this->travelTo(now()->setDateTime(2026, 11, 2, 12, 0));
        $this->page->update($pageAttributes);
        $this->link->update(['url' => 'https://example.com/private-current-target', ...$linkAttributes]);

        $this
            ->{$method}('/go/'.$this->link->id)
            ->assertNotFound()
            ->assertHeaderMissing('Location')
            ->assertHeaderMissing('Set-Cookie')
            ->assertDontSee('private-current-target');

        $this->assertDatabaseCount('link_clicks', 0);
    }

    public static function availableSchedules(): iterable
    {
        foreach (['get', 'post'] as $method) {
            yield $method.' no schedule' => [$method, null, null];
            yield $method.' active interval' => [$method, '2026-11-02 11:59:59', '2026-11-02 12:00:01'];
            yield $method.' exact start' => [$method, '2026-11-02 12:00:00', null];
            yield $method.' exact end' => [$method, null, '2026-11-02 12:00:00'];
        }
    }

    #[DataProvider('availableSchedules')]
    public function test_public_link_records_clicks_with_inclusive_schedule_boundaries(
        string $method,
        ?string $start,
        ?string $end,
    ): void {
        $this->travelTo(now()->setDateTime(2026, 11, 2, 12, 0));
        $this->link->update(['schedule_start' => $start, 'schedule_end' => $end]);

        $response = $this->{$method}('/go/'.$this->link->id);

        if ($method === 'get') {
            $response->assertRedirect('https://example.com/target');
        } else {
            $response->assertNoContent()->assertHeaderMissing('Location');
        }

        $this->assertDatabaseCount('link_clicks', 1);
        $this->assertDatabaseHas('link_clicks', ['link_id' => $this->link->id, 'page_id' => $this->page->id]);
    }

    public function test_multiple_clicks_create_multiple_records(): void
    {
        $this->get('/go/'.$this->link->id);
        $this->get('/go/'.$this->link->id);
        $this->get('/go/'.$this->link->id);

        $this->assertDatabaseCount('link_clicks', 3);
    }

    public function test_click_records_correct_page_id(): void
    {
        $this->get('/go/'.$this->link->id);

        $click = LinkClick::first();
        $this->assertSame($this->page->id, $click->page_id);
    }

    public function test_strict_redirect_with_utms_waits_for_browser_preferences(): void
    {
        DB::table('global_settings')->updateOrInsert(
            ['key' => 'strict_eu_compliance_mode'], ['value' => 'true'],
        );
        $this->get('/go/'.$this->link->id.'?utm_source=newsletter')
            ->assertOk()->assertHeaderMissing('Set-Cookie')->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSee('https://example.com/target');
        $this->assertDatabaseCount('link_clicks', 0);
        $this->get('/go/'.$this->link->id)
            ->assertRedirect('https://example.com/target')->assertHeaderMissing('Set-Cookie');
        $this->assertDatabaseCount('link_clicks', 1);
    }

    public function test_strict_beacon_only_records_utms_with_current_statistics_consent(): void
    {
        DB::table('global_settings')->updateOrInsert(
            ['key' => 'strict_eu_compliance_mode'], ['value' => 'true'],
        );
        $this->postJson('/go/'.$this->link->id, ['utm_source' => 'denied'])
            ->assertNoContent()->assertHeaderMissing('Set-Cookie');
        $this->assertNull(LinkClick::first()->utm_source);
        $this->postJson('/go/'.$this->link->id, [
            'statistics_consent' => true, 'information_version' => 1, 'utm_source' => 'allowed',
        ])->assertNoContent()->assertHeaderMissing('Set-Cookie');
        $this->assertDatabaseHas('link_clicks', ['utm_source' => 'allowed']);
    }

    public function test_strict_form_post_records_utms_with_validated_consent(): void
    {
        DB::table('global_settings')->updateOrInsert(
            ['key' => 'strict_eu_compliance_mode'], ['value' => 'true'],
        );
        $this->post('/go/'.$this->link->id, [
            'statistics_consent' => '1', 'information_version' => '1', 'utm_source' => 'form',
        ])->assertNoContent()->assertHeaderMissing('Set-Cookie');
        $this->assertDatabaseHas('link_clicks', ['utm_source' => 'form']);
    }
}
