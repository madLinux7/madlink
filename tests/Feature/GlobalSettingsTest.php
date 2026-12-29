<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Legal;
use App\Models\Page;
use App\Models\User;
use App\Services\GlobalSettingsService;
use App\Services\MailAvailabilityService;
use App\Services\MediaLimitsService;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class GlobalSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_defaults_schema_and_public_payload_are_minimal(): void
    {
        $this->assertSame(['key', 'value'], array_column(DB::select('PRAGMA table_info(global_settings)'), 'name'));
        $this
            ->getJson('/api/v1/auth/features')
            ->assertOk()
            ->assertExactJson([
                'data' => ['forgot_password_feature' => false, 'email_invites_feature' => false, 'central_legal_text_management' => false, 'strict_eu_compliance_mode' => false, 'mcp_server' => false],
                'message' => 'Success',
                'errors' => null,
            ]);
        $this->getJson('/api/v1/settings/global')->assertUnauthorized();
    }

    public function test_only_superadmin_can_read_and_write(): void
    {
        Sanctum::actingAs(User::factory()->owner()->create());
        $this->getJson('/api/v1/settings/global')->assertForbidden();
        $this->putJson('/api/v1/settings/global', $this->flags())->assertForbidden();
        $this->putJson('/api/v1/settings/global', ['limits' => ['max_image_dimension' => 300]])->assertForbidden();
        Sanctum::actingAs(User::factory()->superadmin()->create());
        $this
            ->getJson('/api/v1/settings/global')
            ->assertOk()
            ->assertJsonPath('data.stored.forgot_password_feature', false)
            ->assertJsonPath('data.mail_available', false);
    }

    public function test_strict_booleans_unknown_keys_and_atomic_activation_guard(): void
    {
        Sanctum::actingAs(User::factory()->superadmin()->create());
        foreach ([0, 1, 'true', 'false', '1', null, []] as $invalid) {
            $this->putJson('/api/v1/settings/global', [
                'forgot_password_feature' => $invalid,
                'email_invites_feature' => false,
            ])->assertUnprocessable();
        }
        $this->putJson('/api/v1/settings/global', [])->assertUnprocessable();
        $this->putJson('/api/v1/settings/global', [...$this->flags(), 'unknown' => false])->assertUnprocessable();
        $this->putJson('/api/v1/settings/global', $this->flags(true))->assertUnprocessable();
        $this->assertSame(['false', 'false'], DB::table('global_settings')->whereIn('key', ['forgot_password_feature', 'email_invites_feature'])->pluck('value')->all());
        $this
            ->mock(MailAvailabilityService::class)
            ->shouldReceive('status')
            ->andReturn(['available' => true, 'reason' => null]);
        $this
            ->putJson('/api/v1/settings/global', $this->flags(true))
            ->assertOk()
            ->assertJsonPath('data.effective.email_invites_feature', true);
        $this->assertSame(['true', 'true'], DB::table('global_settings')->whereIn('key', ['forgot_password_feature', 'email_invites_feature'])->pluck('value')->all());
    }

    public function test_mail_outage_preserves_stored_values_and_later_success_unlocks_same_service(): void
    {
        DB::table('global_settings')->update(['value' => 'true']);
        $mock = $this->mock(MailAvailabilityService::class);
        $mock->shouldReceive('status')->andReturn(['available' => false, 'reason' => 'mail_connection_failed'], [
            'available' => true,
            'reason' => null,
        ]);
        $service = app(GlobalSettingsService::class);
        $this->assertSame($this->flags(true), $service->snapshot()['stored']);
        $this->assertSame($this->flags(true), $service->snapshot()['effective']);
        DB::table('global_settings')->where('key', 'forgot_password_feature')->update(['value' => 'TRUE']);
        $this->assertFalse($service->snapshot()['stored']['forgot_password_feature']);
    }

    public function test_limits_have_numeric_defaults_and_save_without_mail(): void
    {
        Sanctum::actingAs(User::factory()->superadmin()->create());
        $this->getJson('/api/v1/settings/global')->assertOk()->assertJsonPath('data.limits', [
            'max_image_dimension' => 2560,
            'max_media_size' => 52_428_800,
        ]);
        $service = app(MediaLimitsService::class);
        $this->assertSame(2560, $service->maxImageDimension());
        $this->putJson('/api/v1/settings/global', ['limits' => [
            'max_image_dimension' => 200,
            'max_media_size' => 1_048_576,
        ]])->assertOk()->assertJsonPath('data.limits.max_image_dimension', 200);
        $this->assertSame(200, $service->maxImageDimension());
        $this->assertSame(1_048_576, $service->maxMediaSize());
        $this->assertSame($this->flags(), app(GlobalSettingsService::class)->snapshot()['stored']);
        $this->getJson('/api/v1/auth/features')->assertJsonMissingPath('data.limits');
    }

    public function test_limit_values_are_strict_and_transport_bound(): void
    {
        Sanctum::actingAs(User::factory()->superadmin()->create());
        foreach ([199, 16_384, 2560.5, '2560', null, true] as $invalid) {
            $this->putJson('/api/v1/settings/global', ['limits' => [
                'max_image_dimension' => $invalid,
            ]])->assertUnprocessable()->assertJsonValidationErrors('limits.max_image_dimension');
        }
        foreach ([0, -1, 1.5, '1024', null, true, PHP_INT_MAX] as $invalid) {
            $this->putJson('/api/v1/settings/global', ['limits' => [
                'max_media_size' => $invalid,
            ]])->assertUnprocessable()->assertJsonValidationErrors('limits.max_media_size');
        }
        $this->putJson('/api/v1/settings/global', ['limits' => ['unknown' => 1]])->assertUnprocessable();
        $this->putJson('/api/v1/settings/global', ['limits' => []])->assertUnprocessable();
        $this->putJson('/api/v1/settings/global', ['limits' => ['max_image_dimension' => 16_383]])
            ->assertOk()->assertJsonPath('data.limits.max_image_dimension', 16_383);
    }

    public function test_transport_boundary_and_combined_update_are_atomic(): void
    {
        Sanctum::actingAs(User::factory()->superadmin()->create());
        $this->partialMock(MediaLimitsService::class)->shouldReceive('transportMaximum')->andReturn(2_097_152);
        $this->putJson('/api/v1/settings/global', ['limits' => ['max_media_size' => 2_097_152]])
            ->assertOk()->assertJsonPath('data.limits.max_media_size', 2_097_152);
        $this->putJson('/api/v1/settings/global', ['limits' => ['max_media_size' => 2_097_153]])
            ->assertUnprocessable()->assertJsonValidationErrors('limits.max_media_size')
            ->assertJson(['errors' => ['limits.max_media_size' => ['code' => 'media_transport_limit', 'params' => ['max_bytes' => 2_097_152]]]]);
        $this->putJson('/api/v1/settings/global', [
            ...$this->flags(true),
            'limits' => ['max_image_dimension' => 300],
        ])->assertUnprocessable();
        $this->getJson('/api/v1/settings/global')->assertOk()
            ->assertJsonPath('data.limits.max_image_dimension', 2560)
            ->assertJsonPath('data.limits.max_media_size', 2_097_152)
            ->assertJsonPath('data.stored.forgot_password_feature', false);
    }

    public function test_limit_errors_are_locale_independent_codes_with_parameters(): void
    {
        Sanctum::actingAs(User::factory()->superadmin()->create());
        $this->partialMock(MediaLimitsService::class)->shouldReceive('transportMaximum')->andReturn(2_097_152);
        foreach (['de', 'en'] as $locale) {
            app()->setLocale($locale);
            $this->putJson('/api/v1/settings/global', ['limits' => ['max_media_size' => 2_097_153]])
                ->assertUnprocessable()->assertExactJson([
                    'data' => null,
                    'message' => 'validation_failed',
                    'errors' => ['limits.max_media_size' => [
                        'code' => 'media_transport_limit', 'params' => ['max_bytes' => 2_097_152],
                    ]],
                ]);
            $this->putJson('/api/v1/settings/global', ['limits' => ['max_image_dimension' => 199]])
                ->assertUnprocessable()->assertJson(['errors' => ['limits.max_image_dimension' => [
                    'code' => 'invalid_image_dimension', 'params' => ['min' => 200, 'max' => 16383],
                ]]]);
            $this->putJson('/api/v1/settings/global', ['limits' => ['max_media_size' => 0]])
                ->assertUnprocessable()->assertJson(['errors' => ['limits.max_media_size' => [
                    'code' => 'invalid_media_size', 'params' => [],
                ]]]);
        }
    }

    public function test_legal_management_is_independent_of_mail_and_superadmin_only(): void
    {
        Sanctum::actingAs(User::factory()->superadmin()->create());
        $this->putJson('/api/v1/settings/global', [...$this->flags(), 'central_legal_text_management' => true])
            ->assertOk()->assertJsonPath('data.effective.central_legal_text_management', true);
        $this->assertSame('1', DB::table('global_settings')->where('key', 'legal_infrastructure_revision')->value('value'));
        $this->putJson('/api/v1/settings/global', [...$this->flags(), 'central_legal_text_management' => true])->assertOk();
        $this->assertSame('1', DB::table('global_settings')->where('key', 'legal_infrastructure_revision')->value('value'));
        $this->getJson('/api/v1/settings/global/legal-management-impact')->assertOk()->assertJsonPath('data.pages', []);
        Sanctum::actingAs(User::factory()->owner()->create());
        $this->getJson('/api/v1/settings/global/legal-management-impact')->assertForbidden();
    }

    public function test_impact_includes_drafts_and_broken_themes_once(): void
    {
        $admin = User::factory()->superadmin()->create();
        $privacy = Legal::query()->create(['type' => 'privacy_policy', 'name' => 'Privacy', 'privacy_config' => []]);
        $pages = collect([
            Page::factory()->create(['title' => 'Draft', 'is_published' => false, 'theme' => 'broken-theme']),
            Page::factory()->create(['title' => 'Published', 'is_published' => true]),
        ]);
        foreach ($pages as $page) {
            $page->legals()->attach($privacy);
        }
        Sanctum::actingAs($admin);
        $response = $this->getJson('/api/v1/settings/global/legal-management-impact')->assertOk()->assertJsonCount(2, 'data.pages');
        $this->assertEqualsCanonicalizing($pages->pluck('id')->all(), array_column($response->json('data.pages'), 'id'));
        $this->assertEqualsCanonicalizing(['Draft', 'Published'], array_column($response->json('data.pages'), 'name'));
    }

    public function test_legal_management_can_toggle_during_mail_outage_with_stored_mail_features_enabled(): void
    {
        DB::table('global_settings')->whereIn('key', ['forgot_password_feature', 'email_invites_feature'])->update(['value' => 'true']);
        $this->mock(MailAvailabilityService::class)->shouldReceive('status')->andReturn([
            'available' => false, 'reason' => 'mail_connection_failed',
        ]);
        Sanctum::actingAs(User::factory()->superadmin()->create());

        foreach ([true, false] as $enabled) {
            $this->putJson('/api/v1/settings/global', [...$this->flags(true), 'central_legal_text_management' => $enabled])
                ->assertOk()
                ->assertJsonPath('data.stored.forgot_password_feature', true)
                ->assertJsonPath('data.stored.email_invites_feature', true)
                ->assertJsonPath('data.effective.forgot_password_feature', false)
                ->assertJsonPath('data.effective.email_invites_feature', false)
                ->assertJsonPath('data.effective.central_legal_text_management', $enabled);
        }

        DB::table('global_settings')->where('key', 'email_invites_feature')->update(['value' => 'false']);
        $this->putJson('/api/v1/settings/global', $this->flags(true))->assertUnprocessable();
        $this->assertSame('false', DB::table('global_settings')->where('key', 'email_invites_feature')->value('value'));
    }

    private function flags(bool $value = false): array
    {
        return ['forgot_password_feature' => $value, 'central_legal_text_management' => $value, 'strict_eu_compliance_mode' => $value, 'email_invites_feature' => $value, 'mcp_server' => $value];
    }

    public function test_one_switch_changes_and_the_others_stay(): void
    {
        DB::table('global_settings')->where('key', 'strict_eu_compliance_mode')->update(['value' => 'true']);
        $this->actingAs(User::factory()->superadmin()->create());

        // An installation that was set up before the switch existed has no row for it.
        DB::table('global_settings')->where('key', 'mcp_server')->delete();
        $this->getJson('/api/v1/settings/global')->assertOk()->assertJsonPath('data.effective.mcp_server', false);

        $this->putJson('/api/v1/settings/global', ['mcp_server' => true])
            ->assertOk()
            ->assertJsonPath('data.effective.mcp_server', true)
            ->assertJsonPath('data.stored', [...$this->flags(), 'strict_eu_compliance_mode' => true, 'mcp_server' => true]);
    }

    public function test_strict_mode_is_independent_of_mail_and_central_legal_management(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $this->putJson('/api/v1/settings/global', [...$this->flags(false), 'strict_eu_compliance_mode' => true])
            ->assertOk()->assertJsonPath('data.effective.strict_eu_compliance_mode', true)
            ->assertJsonPath('data.effective.central_legal_text_management', false);
    }
}
