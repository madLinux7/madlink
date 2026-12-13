<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Enums\LegalType;
use App\Models\Legal;
use App\Models\Page;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

final class InstanceLegalAssignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_anonymous_lookup_names_only_the_public_address_of_assigned_texts(): void
    {
        $this->getJson('/api/v1/instance-legals')
            ->assertOk()
            ->assertExactJson(['data' => ['imprint' => null, 'privacy_policy' => null], 'message' => 'Success', 'errors' => null]);

        $imprint = $this->imprint();
        $imprint->pages()->attach(Page::factory()->create());
        $this->markInstanceWide($imprint);
        $this->markInstanceWide($this->privacyPolicy());

        $this->getJson('/api/v1/instance-legals')
            ->assertOk()
            ->assertExactJson(['data' => [
                'imprint' => rtrim((string) config('app.url'), '/').'/imprint',
                'privacy_policy' => rtrim((string) config('app.url'), '/').'/data-privacy',
            ], 'message' => 'Success', 'errors' => null]);
    }

    public function test_anonymous_lookup_skips_an_assigned_text_that_could_not_be_delivered(): void
    {
        $this->markInstanceWide(Legal::create(['name' => 'Empty', 'type' => LegalType::PrivacyPolicy]));

        $this->getJson('/api/v1/instance-legals')->assertOk()->assertJsonPath('data.privacy_policy', null);
    }

    public function test_superadmin_assigns_moves_and_removes_the_instance_text(): void
    {
        Sanctum::actingAs(User::factory()->superadmin()->create());
        $first = $this->imprint();
        $second = $this->imprint();
        $privacy = $this->privacyPolicy();
        $this->markInstanceWide($privacy);

        $this->putJson('/api/v1/instance-legals/imprint', ['legal_id' => $first->id])->assertOk();
        $this->assertTrue($first->refresh()->instance_wide);

        $this->putJson('/api/v1/instance-legals/imprint', ['legal_id' => $second->id])
            ->assertOk()
            ->assertJsonFragment(['id' => $second->id, 'instance_wide' => true])
            ->assertJsonFragment(['id' => $first->id, 'instance_wide' => false]);
        $this->assertFalse($first->refresh()->instance_wide);
        $this->assertTrue($second->refresh()->instance_wide);

        $this->putJson('/api/v1/instance-legals/imprint', ['legal_id' => null])->assertOk();
        $this->assertFalse($second->refresh()->instance_wide);
        $this->assertTrue($privacy->refresh()->instance_wide);
    }

    public function test_only_holders_of_the_instance_right_may_assign(): void
    {
        $legal = $this->imprint();

        Sanctum::actingAs($this->legalEditor());
        $this->putJson('/api/v1/instance-legals/imprint', ['legal_id' => $legal->id])->assertForbidden();
        $this->assertFalse($legal->refresh()->instance_wide);

        Sanctum::actingAs($this->instanceEditor());
        $this->putJson('/api/v1/instance-legals/imprint', ['legal_id' => $legal->id])->assertOk();
        $this->assertTrue($legal->refresh()->instance_wide);
    }

    public function test_assignment_rejects_other_types_and_unknown_texts(): void
    {
        Sanctum::actingAs(User::factory()->superadmin()->create());
        $privacy = $this->privacyPolicy();
        $terms = Legal::create(['name' => 'Terms', 'type' => LegalType::TermsOfService, 'content_markdown' => 'Terms']);

        $this->putJson('/api/v1/instance-legals/imprint', ['legal_id' => $privacy->id])
            ->assertUnprocessable()->assertJsonValidationErrors('legal_id');
        $this->putJson('/api/v1/instance-legals/imprint', ['legal_id' => '01KYSSS4SW7K4A09SB9AYJ0KDA'])
            ->assertUnprocessable()->assertJsonValidationErrors('legal_id');
        $this->putJson('/api/v1/instance-legals/imprint', [])
            ->assertUnprocessable()->assertJsonValidationErrors('legal_id');
        $this->putJson('/api/v1/instance-legals/terms_of_service', ['legal_id' => $terms->id])->assertNotFound();
        $this->putJson('/api/v1/instance-legals/cancellation_policy', ['legal_id' => null])->assertNotFound();

        $this->assertFalse($privacy->refresh()->instance_wide);
        $this->assertFalse($terms->refresh()->instance_wide);
    }

    public function test_assignment_requires_authentication(): void
    {
        $this->putJson('/api/v1/instance-legals/imprint', ['legal_id' => null])->assertUnauthorized();
    }

    public function test_instance_text_is_read_only_without_the_instance_right(): void
    {
        $legal = $this->imprint();
        $this->markInstanceWide($legal);

        Sanctum::actingAs($this->legalEditor());
        $this->getJson("/api/v1/legals/{$legal->id}")
            ->assertOk()
            ->assertJsonPath('data.instance_wide', true)
            ->assertJsonPath('data.permissions.update', false);
        $this->putJson("/api/v1/legals/{$legal->id}", ['name' => 'Changed', 'company' => 'Changed'])->assertForbidden();
        $this->putJson("/api/v1/legals/{$legal->id}", ['name' => 'Imprint', 'external_url' => 'https://example.com/imprint'])->assertForbidden();
        $this->assertSame('Company', $legal->refresh()->company);
        $this->assertNull($legal->external_url);

        Sanctum::actingAs($this->instanceEditor());
        $this->getJson("/api/v1/legals/{$legal->id}")->assertOk()->assertJsonPath('data.permissions.update', true);
        $this->putJson("/api/v1/legals/{$legal->id}", ['name' => 'Imprint', 'company' => 'Changed'])->assertOk();
        $this->assertSame('Changed', $legal->refresh()->company);

        $legal->forceFill(['instance_wide' => false])->save();
        Sanctum::actingAs($this->legalEditor());
        $this->putJson("/api/v1/legals/{$legal->id}", ['name' => 'Imprint', 'company' => 'Again'])->assertOk();
    }

    public function test_infrastructure_review_of_an_instance_text_requires_the_instance_right(): void
    {
        $legal = Legal::create(['name' => 'Privacy', 'type' => LegalType::PrivacyPolicy, 'external_url' => 'https://example.com/privacy']);
        $this->markInstanceWide($legal);

        Sanctum::actingAs($this->legalEditor());
        $this->postJson("/api/v1/legals/{$legal->id}/infrastructure-review", ['revision' => 1])->assertForbidden();
    }

    public function test_instance_text_cannot_be_deleted_by_anyone_until_unassigned(): void
    {
        $page = Page::factory()->create();
        $legal = $this->imprint();
        $legal->pages()->attach($page);
        $this->markInstanceWide($legal);
        $superadmin = User::factory()->superadmin()->create();
        Sanctum::actingAs($superadmin);

        $this->getJson("/api/v1/legals/{$legal->id}")->assertOk()->assertJsonPath('data.permissions.delete', false);
        $this->deleteJson("/api/v1/legals/{$legal->id}", ['force' => true, 'affected_page_ids' => [$page->id]])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'The legal configuration is assigned instance-wide. Remove that assignment before deleting it.');
        $this->assertDatabaseHas('legals', ['id' => $legal->id]);

        $unassignedPageless = $this->imprint();
        $this->markInstanceWide($unassignedPageless);
        Sanctum::actingAs(User::factory()->owner()->create());
        $this->deleteJson("/api/v1/legals/{$unassignedPageless->id}")->assertUnprocessable();
        $this->assertDatabaseHas('legals', ['id' => $unassignedPageless->id]);

        $unassignedPageless->forceFill(['instance_wide' => false])->save();
        $this->deleteJson("/api/v1/legals/{$unassignedPageless->id}")->assertOk();
        $this->assertDatabaseMissing('legals', ['id' => $unassignedPageless->id]);
    }

    public function test_the_type_of_a_saved_text_cannot_change(): void
    {
        Sanctum::actingAs(User::factory()->superadmin()->create());
        $legal = $this->imprint();

        $this->putJson("/api/v1/legals/{$legal->id}", ['name' => 'Imprint', 'type' => 'privacy_policy', 'privacy_config' => ['company' => 'X']])
            ->assertUnprocessable()->assertJsonValidationErrors('type');
        $this->putJson("/api/v1/legals/{$legal->id}", ['name' => 'Imprint', 'type' => 'imprint', 'company' => 'Company'])->assertOk();
        $this->assertSame(LegalType::Imprint, $legal->refresh()->type);
    }

    private function imprint(): Legal
    {
        return Legal::create(['name' => 'Imprint', 'type' => LegalType::Imprint, 'company' => 'Company', 'address' => 'Street 1', 'email' => 'imprint@example.com']);
    }

    private function privacyPolicy(): Legal
    {
        return Legal::create(['name' => 'Privacy', 'type' => LegalType::PrivacyPolicy, 'external_url' => 'https://example.com/privacy']);
    }

    private function markInstanceWide(Legal $legal): void
    {
        $legal->forceFill(['instance_wide' => true])->save();
    }

    private function legalEditor(): User
    {
        return User::factory()->owner()->withGlobalPermissions(['legal_create' => false, 'legal_edit' => true, 'legal_delete' => false])->create();
    }

    private function instanceEditor(): User
    {
        return User::factory()->owner()->withGlobalPermissions([
            'legal_create' => false,
            'legal_edit' => true,
            'legal_delete' => false,
            'instance_wide_legals_edit' => true,
        ])->create();
    }
}
