<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Enums\InfrastructureCategory;
use App\Models\LegalInfrastructure;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class LegalInfrastructureTest extends TestCase
{
    use RefreshDatabase;

    public function test_fixed_categories_and_disabled_writes(): void
    {
        $this->assertSame(7, LegalInfrastructure::query()->count());
        foreach (LegalInfrastructure::query()->get() as $category) {
            $this->assertSame(['status' => 'not_used', 'services' => []], $category->config);
        }
        $this->assertSame(['status' => 'not_used', 'services' => []], LegalInfrastructure::factory()->make()->config);
        $user = User::factory()->withGlobalPermissions(['infrastructure_edit' => true])->create();
        $this->actingAs($user)->getJson('/api/v1/legal-infrastructure')->assertOk()->assertJsonPath('data.enabled', false);
        $this->putJson('/api/v1/legal-infrastructure', $this->payload())->assertForbidden();
        DB::table('global_settings')->where('key', 'central_legal_text_management')->update(['value' => 'true']);
        $this->putJson('/api/v1/legal-infrastructure', $this->payload())->assertOk()->assertJsonPath('data.revision', 1);
        $this->putJson('/api/v1/legal-infrastructure', $this->payload())->assertConflict();
    }

    public function test_all_categories_are_required_and_unknown_scopes_rejected(): void
    {
        $user = User::factory()->withGlobalPermissions(['infrastructure_edit' => true])->create();
        $payload = $this->payload();
        unset($payload['categories']['hosting']);
        $this->actingAs($user)->putJson('/api/v1/legal-infrastructure', $payload)->assertUnprocessable();
        $payload = $this->payload();
        $payload['categories']['other'] = ['status' => 'not_used', 'services' => []];
        $this->putJson('/api/v1/legal-infrastructure', $payload)->assertUnprocessable();
    }

    public function test_legal_and_theme_permissions_do_not_authorize_infrastructure_edits(): void
    {
        DB::table('global_settings')->where('key', 'central_legal_text_management')->update(['value' => 'true']);
        $user = User::factory()->owner()->withGlobalPermissions([
            'legal_create' => true,
            'legal_edit' => true,
            'legal_delete' => true,
            'theme_install' => true,
            'theme_uninstall' => true,
            'infrastructure_edit' => false,
        ])->create();

        $this->actingAs($user)->putJson('/api/v1/legal-infrastructure', $this->payload())->assertForbidden();
        $this->assertDatabaseHas('global_settings', ['key' => 'legal_infrastructure_revision', 'value' => '0']);
        $this->assertSame(['status' => 'not_used', 'services' => []], LegalInfrastructure::query()->findOrFail('hosting')->config);
    }

    public function test_only_infrastructure_editors_can_read_the_infrastructure(): void
    {
        DB::table('global_settings')->where('key', 'central_legal_text_management')->update(['value' => 'true']);
        LegalInfrastructure::query()->findOrFail('hosting')->update(['config' => [
            'status' => 'configured',
            'services' => [['provider' => 'Public Hosting Provider', 'evidence_notes' => 'PRIVATE infrastructure evidence']],
        ]]);
        $owner = User::factory()->owner()->withGlobalPermissions(['infrastructure_edit' => false])->create();
        $employee = User::factory()->employee($owner)->create();
        $manager = User::factory()->owner()->withGlobalPermissions(['infrastructure_edit' => true])->create();
        $superadmin = User::factory()->superadmin()->create();

        $this->getJson('/api/v1/legal-infrastructure')->assertUnauthorized();
        foreach ([$owner, $employee] as $reader) {
            $this->actingAs($reader)->getJson('/api/v1/legal-infrastructure')->assertForbidden()
                ->assertJsonStructure(['data', 'message', 'errors'])
                ->assertDontSee('Public Hosting Provider');
        }
        foreach ([$manager, $superadmin] as $editor) {
            $this->actingAs($editor)->getJson('/api/v1/legal-infrastructure')->assertOk()
                ->assertJsonPath('data.categories.hosting.services.0.evidence_notes', 'PRIVATE infrastructure evidence');
        }
    }

    public function test_users_without_infrastructure_access_still_generate_privacy_texts_from_it(): void
    {
        DB::table('global_settings')->where('key', 'central_legal_text_management')->update(['value' => 'true']);
        LegalInfrastructure::query()->findOrFail('hosting')->update(['config' => [
            'status' => 'configured',
            'services' => [['provider' => 'Public Hosting Provider', 'evidence_notes' => 'PRIVATE infrastructure evidence']],
        ]]);
        LegalInfrastructure::query()->findOrFail('mail')->update(['config' => [
            'status' => 'configured',
            'services' => [['provider' => 'Incomplete Mailer']],
        ]]);
        $author = User::factory()->owner()->withGlobalPermissions(['legal_create' => true, 'infrastructure_edit' => false])->create();
        $this->actingAs($author)->getJson('/api/v1/legal-infrastructure')->assertForbidden();

        $preview = $this->postJson('/api/v1/legals/preview/privacy', [
            'privacy_config' => ['company' => 'Example', 'dsb_status' => 'not_appointed'],
            'lang' => 'de',
        ])->assertOk();
        $this->assertStringContainsString('Public Hosting Provider', $preview->json('data.html'));
        $this->assertStringNotContainsString('PRIVATE infrastructure evidence', $preview->json('data.html'));

        $legal = $this->postJson('/api/v1/legals', [
            'type' => 'privacy_policy',
            'name' => 'Privacy',
            'company' => 'Example',
            'address' => 'Berlin',
            'email' => 'privacy@example.test',
            'privacy_config' => ['company' => 'Example', 'dsb_status' => 'not_appointed'],
        ])->assertCreated();
        $this->assertStringContainsString('Public Hosting Provider', (string) $legal->json('data.content_html'));
        $this->assertContains('service_incomplete', array_column($legal->json('data.completeness.warnings'), 'code'));
    }

    public function test_validated_numeric_revision_strings_do_not_cause_false_conflicts(): void
    {
        DB::table('global_settings')->where('key', 'central_legal_text_management')->update(['value' => 'true']);
        $user = User::factory()->withGlobalPermissions(['infrastructure_edit' => true])->create();
        $payload = $this->payload();
        $payload['revision'] = '0';

        $this->actingAs($user)->putJson('/api/v1/legal-infrastructure', $payload)
            ->assertOk()->assertJsonPath('data.revision', 1);
    }

    public function test_status_changes_preserve_services_after_saving_and_reloading(): void
    {
        DB::table('global_settings')->where('key', 'central_legal_text_management')->update(['value' => 'true']);
        $user = User::factory()->withGlobalPermissions(['infrastructure_edit' => true])->create();
        $this->actingAs($user);
        $payload = $this->payload();
        $services = [[
            'provider' => 'Retained Hosting Provider',
            'address' => 'Provider Street 1',
            'countries' => ['Germany'],
            'purpose' => 'Hosting',
            'data_categories' => ['Page content'],
            'recipient_role' => 'Processor',
            'retention' => 'During processing',
            'third_country_status' => 'no',
            'target_country' => null,
            'transfer_mechanism' => null,
            'evidence_notes' => 'Internal evidence',
        ]];

        foreach (['configured', 'not_used', 'configured'] as $revision => $status) {
            $payload['revision'] = $revision;
            $payload['categories']['hosting'] = ['status' => $status, 'services' => $services];

            $this->putJson('/api/v1/legal-infrastructure', $payload)->assertOk()
                ->assertJsonPath('data.categories.hosting.status', $status)
                ->assertJsonPath('data.categories.hosting.services', $services);
            $this->getJson('/api/v1/legal-infrastructure')->assertOk()
                ->assertJsonPath('data.categories.hosting.status', $status)
                ->assertJsonPath('data.categories.hosting.services', $services);
            $this->assertSame($payload['categories']['hosting'], LegalInfrastructure::query()->findOrFail('hosting')->config);
        }
    }

    public function test_configured_categories_still_require_at_least_one_service(): void
    {
        DB::table('global_settings')->where('key', 'central_legal_text_management')->update(['value' => 'true']);
        $user = User::factory()->withGlobalPermissions(['infrastructure_edit' => true])->create();
        $payload = $this->payload();
        $payload['categories']['hosting']['status'] = 'configured';

        $this->actingAs($user)->putJson('/api/v1/legal-infrastructure', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('categories.hosting.services');
    }

    public function test_invalid_category_status_is_rejected(): void
    {
        DB::table('global_settings')->where('key', 'central_legal_text_management')->update(['value' => 'true']);
        $user = User::factory()->withGlobalPermissions(['infrastructure_edit' => true])->create();
        $payload = $this->payload();
        $payload['categories']['hosting']['status'] = 'invalid-state';

        $this->actingAs($user)->putJson('/api/v1/legal-infrastructure', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('categories.hosting.status');
    }

    private function payload(int $revision = 0): array
    {
        $categories = [];
        foreach (InfrastructureCategory::cases() as $category) {
            $categories[$category->value] = ['status' => 'not_used', 'services' => []];
        }

        return ['revision' => $revision, 'categories' => $categories];
    }
}
