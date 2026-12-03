<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Enums\LegalType;
use App\Models\Legal;
use App\Models\User;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class LegalExternalUrlTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    public function test_creates_external_url_legal(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/v1/legals', [
            'name' => 'Test Legal',
            'type' => 'privacy_policy',
            'external_url' => 'https://example.com/datenschutz',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('data.is_external', true)
            ->assertJsonPath('data.external_url', 'https://example.com/datenschutz')
            ->assertJsonPath('data.is_active', true);

        $this->assertDatabaseHas('legals', [
            'external_url' => 'https://example.com/datenschutz',
        ]);
    }

    public function test_external_url_must_be_valid_url(): void
    {
        $this
            ->actingAs($this->user)
            ->postJson('/api/v1/legals', [
                'name' => 'Test Legal',
                'type' => 'privacy_policy',
                'external_url' => 'not-a-url',
            ])
            ->assertUnprocessable();
    }

    public function test_external_url_cannot_coexist_with_content_markdown(): void
    {
        $this
            ->actingAs($this->user)
            ->postJson('/api/v1/legals', [
                'name' => 'Test Legal',
                'type' => 'terms_of_service',
                'external_url' => 'https://example.com/agb',
                'content_markdown' => '# AGB',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.content_markdown.0', fn ($m) => str_contains((string) $m, 'content_markdown'));
    }

    public function test_external_url_cannot_coexist_with_privacy_config(): void
    {
        $this
            ->actingAs($this->user)
            ->postJson('/api/v1/legals', [
                'name' => 'Test Legal',
                'type' => 'privacy_policy',
                'external_url' => 'https://example.com/ds',
                'privacy_config' => ['company' => 'X'],
            ])
            ->assertUnprocessable();
    }

    public function test_external_url_skips_required_content_check(): void
    {
        // TOS without external_url requires content_markdown; with external_url it skips.
        $this
            ->actingAs($this->user)
            ->postJson('/api/v1/legals', [
                'name' => 'Test Legal',
                'type' => 'terms_of_service',
                'external_url' => 'https://example.com/agb',
            ])
            ->assertCreated();
    }

    public function test_update_to_external_url_clears_content_fields(): void
    {
        $legal = Legal::create([
            'name' => 'Test Legal',
            'type' => LegalType::TermsOfService,
            'content_markdown' => '# Old',
            'content_html' => '<h1>Old</h1>',
        ]);

        $this->actingAs($this->user)->putJson("/api/v1/legals/{$legal->id}", [
            'name' => 'Test Legal',
            'type' => 'terms_of_service',
            'external_url' => 'https://example.com/agb',
        ])->assertOk();

        $legal->refresh();
        $this->assertSame('https://example.com/agb', $legal->external_url);
        $this->assertNull($legal->content_markdown);
        $this->assertNull($legal->content_html);
    }

    public function test_invalid_long_url_rejected(): void
    {
        $this
            ->actingAs($this->user)
            ->postJson('/api/v1/legals', [
                'name' => 'Test Legal',
                'type' => 'privacy_policy',
                'external_url' => 'https://example.com/'.str_repeat('a', 2100),
            ])
            ->assertUnprocessable();
    }
}
