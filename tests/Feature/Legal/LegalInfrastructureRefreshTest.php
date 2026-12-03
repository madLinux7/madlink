<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Enums\LegalType;
use App\Models\Legal;
use App\Models\LegalInfrastructure;
use App\Models\Page;
use App\Services\LegalInfrastructureService;
use App\Services\LegalService;
use App\Services\LegalInfrastructureState;
use App\Services\GlobalSettingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use RuntimeException;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class LegalInfrastructureRefreshTest extends TestCase
{
    use RefreshDatabase;

    public function test_refresh_publishes_both_languages_and_preserves_operator(): void
    {
        $legal = $this->legal();
        $this->enable();
        $snapshot = app(LegalInfrastructureState::class)->snapshot();
        app(LegalService::class)->refreshInfrastructure($snapshot);
        $legal->refresh();
        $this->assertSame(1, $legal->generated_revision);
        $this->assertStringContainsString('Verantwortlicher und Geltungsbereich', $legal->content_html);
        $this->assertStringContainsString('Controller and scope', $legal->content_html_en);
        $this->assertStringContainsString('Example Operator', $legal->content_html_en);
        $this->assertSame($legal->content_html_en, app(LegalService::class)->resolvedContent($legal, 'en'));
    }

    public function test_waiting_edit_reloads_other_operator_fields(): void
    {
        $legal = $this->legal();
        $stale = $legal->fresh();
        app(LegalService::class)->updateLegal($legal, ['company' => 'Updated Operator']);
        $updated = app(LegalService::class)->updateLegal($stale, ['name' => 'Renamed document']);
        $this->assertStringContainsString('Updated Operator', $updated->content_html_en);
    }

    public function test_stale_model_cannot_replace_newer_cache_at_same_timestamp(): void
    {
        $this->freezeTime();
        $legal = $this->legal();
        $snapshot = app(LegalInfrastructureState::class)->snapshot();
        app(LegalService::class)->refreshInfrastructure($snapshot);
        $stale = $legal->fresh();
        app(LegalService::class)->updateLegal($legal->fresh(), ['company' => 'New Operator']);
        config(['madlink.analytics_retention_days' => 77]);
        app(LegalService::class)->resolvedContent($stale, 'en', null, $snapshot);
        $this->assertStringContainsString('New Operator', $legal->fresh()->content_html_en);
        DB::table('global_settings')->where('key', 'legal_infrastructure_revision')->update(['value' => '1']);
        $newer = app(LegalInfrastructureState::class)->snapshot();
        app(LegalService::class)->refreshInfrastructure($newer);
        app(LegalService::class)->resolvedContent($legal->fresh(), 'en', null, $snapshot);
        $this->assertSame(1, $legal->fresh()->generated_revision);
    }

    public function test_public_pages_share_updates_but_keep_current_page_campaign_context(): void
    {
        $legal = $this->legal();
        $enabled = Page::factory()->create(['forward_utms' => true]);
        $disabled = Page::factory()->create(['forward_utms' => false]);
        $enabled->legals()->attach($legal);
        $disabled->legals()->attach($legal);
        $snapshot = app(LegalInfrastructureState::class)->snapshot();
        $this->enable();
        $categories = app(LegalInfrastructureState::class)->snapshot()->categories;
        $categories['hosting'] = ['status' => 'configured', 'services' => [['provider' => 'Shared Infrastructure Provider']]];
        app(LegalInfrastructureService::class)->write(['revision' => 1, 'categories' => $categories]);

        foreach (['de', 'en'] as $language) {
            foreach ([$enabled, $disabled] as $page) {
                $this->withHeader('Accept-Language', $language)->get("/{$page->slug}/data-privacy")
                    ->assertOk()->assertSeeText('Shared Infrastructure Provider')->assertSeeText('Example Operator');
            }
        }
        $this->withHeader('Accept-Language', 'en')->get("/{$enabled->slug}/data-privacy")->assertSeeText('This page forwards incoming UTM');
        $this->get("/{$disabled->slug}/data-privacy")->assertDontSeeText('This page forwards incoming UTM');
        $enabled->update(['forward_utms' => false]);
        $this->get("/{$enabled->slug}/data-privacy")->assertDontSeeText('This page forwards incoming UTM');
        app(GlobalSettingsService::class)->update(['central_legal_text_management' => false]);
        foreach ([$enabled, $disabled] as $page) {
            $this->get("/{$page->slug}/data-privacy")->assertOk()->assertDontSeeText('Shared Infrastructure Provider');
            $this->assertSame([$legal->id], $page->legals()->pluck('legals.id')->all());
        }
    }

    public function test_retention_change_refreshes_language_cache_signature(): void
    {
        $legal = $this->legal();
        $this->enable();
        $snapshot = app(LegalInfrastructureState::class)->snapshot();
        app(LegalService::class)->refreshInfrastructure($snapshot);
        $signature = $legal->fresh()->generated_signature;
        config(['madlink.analytics_retention_days' => 123]);
        app(LegalService::class)->resolvedContent($legal->fresh(), 'en');
        $this->assertNotSame($signature, $legal->fresh()->generated_signature);
    }

    public function test_render_failure_rolls_back_revision_and_configuration(): void
    {
        $this->legal();
        $this->enable();
        $snapshot = app(LegalInfrastructureState::class)->snapshot();
        $changedCategories = $snapshot->categories;
        $changedCategories['hosting'] = ['status' => 'configured', 'services' => [['provider' => 'Must roll back']]];
        View::shouldReceive('make')->andThrow(new RuntimeException('Renderer failed'));
        try {
            app(LegalInfrastructureService::class)->write(['revision' => 1, 'categories' => $changedCategories]);
            $this->fail('Expected render failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Renderer failed', $exception->getMessage());
        }
        $this->assertSame(1, app(LegalInfrastructureState::class)->snapshot()->revision);
        $this->assertSame($snapshot->categories, app(LegalInfrastructureState::class)->snapshot()->categories);
        $this->assertSame('previous public document', Legal::query()->firstOrFail()->content_html);
    }

    public function test_disabling_and_reenabling_refreshes_both_languages_and_preserves_configuration(): void
    {
        $legal = $this->legal();
        $categories = app(LegalInfrastructureState::class)->snapshot()->categories;
        $categories['hosting'] = ['status' => 'configured', 'services' => [['provider' => 'Retained Hosting Provider']]];
        $this->enable();
        app(LegalInfrastructureService::class)->write(['revision' => 1, 'categories' => $categories]);
        $settings = app(GlobalSettingsService::class);
        $settings->update(['central_legal_text_management' => false]);
        $this->assertSame(3, app(LegalInfrastructureState::class)->snapshot()->revision);
        $this->assertStringNotContainsString('Anbieterfristen und Backupregeln sind unten angegeben', $legal->fresh()->content_html);
        $this->assertStringNotContainsString('Provider retention and backup rules are listed below', $legal->fresh()->content_html_en);
        foreach (['content_html', 'content_html_en'] as $field) {
            $this->assertStringNotContainsString('Retained Hosting Provider', $legal->fresh()->{$field});
            $this->assertStringContainsString('Example Operator', $legal->fresh()->{$field});
        }
        $this->assertSame($categories, app(LegalInfrastructureState::class)->snapshot()->categories);
        $settings->update(['central_legal_text_management' => true]);
        foreach (['content_html', 'content_html_en'] as $field) {
            $this->assertStringContainsString('Retained Hosting Provider', $legal->fresh()->{$field});
        }
        $this->assertSame(4, app(LegalInfrastructureState::class)->snapshot()->revision);
        $settings->update(['central_legal_text_management' => true]);
        $this->assertSame(4, app(LegalInfrastructureState::class)->snapshot()->revision);
    }

    public function test_failed_feature_toggle_rolls_back_setting_revision_and_generated_text(): void
    {
        $legal = $this->legal();
        $this->enable();
        $snapshot = app(LegalInfrastructureState::class)->snapshot();
        View::shouldReceive('make')->andThrow(new RuntimeException('Toggle render failed'));
        try {
            app(GlobalSettingsService::class)->update(['central_legal_text_management' => false]);
            $this->fail('Expected render failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Toggle render failed', $exception->getMessage());
        }
        $after = app(LegalInfrastructureState::class)->snapshot();
        $this->assertTrue($after->enabled);
        $this->assertSame($snapshot->revision, $after->revision);
        $this->assertSame('previous public document', $legal->fresh()->content_html);
    }

    private function enable(): void
    {
        DB::table('global_settings')->where('key', 'central_legal_text_management')->update(['value' => 'true']);
        DB::table('global_settings')->where('key', 'legal_infrastructure_revision')->update(['value' => '1']);
    }

    private function legal(): Legal
    {
        return Legal::query()->create([
            'type' => LegalType::PrivacyPolicy,
            'name' => 'Privacy', 'company' => 'Example Operator',
            'address' => 'Berlin', 'email' => 'operator@example.com',
            'privacy_config' => ['company' => 'Example Operator', 'address' => 'Berlin', 'email' => 'operator@example.com'],
            'content_html' => 'previous public document',
        ]);
    }
}
