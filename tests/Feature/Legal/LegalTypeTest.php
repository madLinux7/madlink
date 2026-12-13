<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Enums\LegalType;
use App\Models\Legal;
use App\Models\User;
use Override;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class LegalTypeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    public function test_creates_imprint_with_structured_fields(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/v1/legals', [
            'name' => 'Test Legal',
            'type' => 'imprint',
            'company' => 'Test GmbH',
            'address' => 'Teststr. 1',
            'email' => 'test@example.com',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('data.type', 'imprint')
            ->assertJsonPath('data.canonical_path', 'imprint')
            ->assertJsonPath('data.company', 'Test GmbH')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.instance_wide', false);

        $this->assertDatabaseHas('legals', ['type' => 'imprint', 'company' => 'Test GmbH']);
    }

    public function test_type_is_required_on_create(): void
    {
        $this
            ->actingAs($this->user)
            ->postJson('/api/v1/legals', ['company' => 'NoType'])
            ->assertUnprocessable();
    }

    public function test_invalid_type_rejected(): void
    {
        $this
            ->actingAs($this->user)
            ->postJson('/api/v1/legals', ['name' => 'Test Legal', 'type' => 'not_a_type'])
            ->assertUnprocessable();
    }

    public function test_label_for_locale_returns_localized_label_with_english_fallback(): void
    {
        $this->assertSame('Impressum', LegalType::Imprint->labelForLocale('de'));
        $this->assertSame('Imprint', LegalType::Imprint->labelForLocale('en'));
        $this->assertSame('Imprint', LegalType::Imprint->labelForLocale('fr'));
    }

    public function test_type_filter_on_index(): void
    {
        Legal::create([
            'name' => 'Test Legal',
            'type' => LegalType::Imprint,
            'company' => 'Imprint',
        ]);
        Legal::create([
            'name' => 'Test Legal',
            'type' => LegalType::PrivacyPolicy,
            'privacy_config' => ['company' => 'Hetzner'],
        ]);

        $this
            ->actingAs($this->user)
            ->getJson('/api/v1/legals?type=privacy_policy')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'privacy_policy');
    }

    public function test_global_legal_catalog_is_installation_owned(): void
    {
        Legal::create([
            'name' => 'Test Legal',
            'type' => LegalType::Imprint,
            'company' => 'Other',
        ]);

        $this
            ->actingAs($this->user)
            ->getJson('/api/v1/legals')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_can_delete_own_legal(): void
    {
        $legal = Legal::create([
            'name' => 'Test Legal',
            'type' => LegalType::Imprint,
            'company' => 'ToDelete',
        ]);

        $this
            ->actingAs($this->user)
            ->deleteJson("/api/v1/legals/{$legal->id}")
            ->assertOk();

        $this->assertDatabaseMissing('legals', ['id' => $legal->id]);
    }

    public function test_global_delete_capability_applies_to_every_unassigned_legal(): void
    {
        $legal = Legal::create([
            'name' => 'Test Legal',
            'type' => LegalType::Imprint,
            'company' => 'Protected',
        ]);

        $this
            ->actingAs($this->user)
            ->deleteJson("/api/v1/legals/{$legal->id}")
            ->assertOk();

        $this->assertDatabaseMissing('legals', ['id' => $legal->id]);
    }

    public function test_public_paths_are_the_canonical_and_german_paths_of_every_type(): void
    {
        $this->assertEqualsCanonicalizing(
            ['imprint', 'impressum', 'data-privacy', 'datenschutz', 'tos', 'agb', 'cancellation-policy', 'widerruf'],
            LegalType::publicPaths(),
        );
    }

    public function test_saving_a_legal_ignores_the_instance_wide_flag(): void
    {
        $legal = Legal::create(['name' => 'Test Legal', 'type' => LegalType::Imprint, 'company' => 'Test']);

        $this
            ->actingAs($this->user)
            ->putJson("/api/v1/legals/{$legal->id}", ['name' => 'Renamed', 'type' => 'imprint', 'instance_wide' => true])
            ->assertOk();

        $this->assertFalse($legal->refresh()->instance_wide);
    }
}
