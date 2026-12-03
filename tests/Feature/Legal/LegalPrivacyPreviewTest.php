<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Models\User;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class LegalPrivacyPreviewTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    public function test_preview_renders_de_template(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/v1/legals/preview/privacy', [
            'privacy_config' => [
                'company' => 'Test GmbH',
                'address' => 'Berlin',
                'email' => 'test@example.com',
            ],
            'lang' => 'de',
        ]);

        $response->assertOk()->assertJsonStructure(['data' => ['html']]);

        $this->assertStringContainsString('Verantwortlicher und Geltungsbereich', $response->json('data.html'));
        $this->assertStringContainsString('Test GmbH', $response->json('data.html'));
    }

    public function test_preview_renders_en_template(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/v1/legals/preview/privacy', [
            'privacy_config' => [
                'company' => 'Test Inc',
                'address' => 'Berlin',
                'email' => 'test@example.com',
            ],
            'lang' => 'en',
        ]);

        $response->assertOk();
        $this->assertStringContainsString('Controller and scope', $response->json('data.html'));
        $this->assertStringNotContainsString('navigator.sendBeacon', $response->json('data.html'));
        $this->assertStringNotContainsString('localStorage', $response->json('data.html'));
        $this->assertStringContainsString('Google', $response->json('data.html'));
        $this->assertStringContainsString('Test Inc', $response->json('data.html'));
    }

    public function test_preview_defaults_to_de_when_lang_missing(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/v1/legals/preview/privacy', [
            'privacy_config' => ['company' => 'X', 'address' => 'Y', 'email' => 'z@example.com'],
        ]);

        $response->assertOk();
        $this->assertStringContainsString('Verantwortlicher und Geltungsbereich', $response->json('data.html'));
    }

    public function test_preview_requires_privacy_config(): void
    {
        $this
            ->actingAs($this->user)
            ->postJson('/api/v1/legals/preview/privacy', ['lang' => 'de'])
            ->assertUnprocessable();
    }

    public function test_preview_rejects_invalid_lang(): void
    {
        $this
            ->actingAs($this->user)
            ->postJson('/api/v1/legals/preview/privacy', [
                'privacy_config' => ['company' => 'X'],
                'lang' => 'fr',
            ])
            ->assertUnprocessable();
    }

    public function test_both_officer_states_can_be_saved_and_previewed(): void
    {
        $owner = User::factory()->owner()->withGlobalPermissions(['legal_create' => true])->create();
        foreach (['appointed', 'not_appointed'] as $status) {
            $config = [
                'company' => 'Operator', 'address' => 'Berlin', 'email' => 'operator@example.test',
                'dsb_status' => $status, 'dsb_contact' => 'Retained officer contact',
            ];
            $this->actingAs($owner)->postJson('/api/v1/legals/preview/privacy', ['privacy_config' => $config])->assertOk();
            $this->postJson('/api/v1/legals', ['name' => 'Privacy', 'type' => 'privacy_policy', 'privacy_config' => $config])
                ->assertCreated()->assertJsonPath('data.privacy_config.dsb_status', $status)
                ->assertJsonPath('data.privacy_config.dsb_contact', 'Retained officer contact');
        }
    }

    public function test_invalid_officer_state_is_rejected_on_save_and_preview(): void
    {
        $owner = User::factory()->owner()->withGlobalPermissions(['legal_create' => true])->create();
        $config = ['company' => 'Operator', 'dsb_status' => 'invalid-state'];
        $this->actingAs($owner)->postJson('/api/v1/legals/preview/privacy', ['privacy_config' => $config])
            ->assertUnprocessable()->assertJsonValidationErrors('privacy_config.dsb_status');
        $this->postJson('/api/v1/legals', ['name' => 'Privacy', 'type' => 'privacy_policy', 'privacy_config' => $config])
            ->assertUnprocessable()->assertJsonValidationErrors('privacy_config.dsb_status');
    }

    public function test_preview_requires_auth(): void
    {
        $this->postJson('/api/v1/legals/preview/privacy', [
            'privacy_config' => ['company' => 'X'],
        ])->assertUnauthorized();
    }
}
