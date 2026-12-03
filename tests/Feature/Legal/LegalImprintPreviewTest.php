<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Models\User;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class LegalImprintPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_renders_the_unsaved_imprint_in_both_languages(): void
    {
        $this->actingAs(User::factory()->create());

        foreach (['de' => 'Telefon', 'en' => 'Phone'] as $lang => $label) {
            $response = $this->postJson('/api/v1/legals/preview/imprint', [
                'lang' => $lang,
                'company' => '<b>Draft</b>',
                'phone' => '123',
            ])->assertOk();

            $this->assertStringContainsString($label.': 123', $response->json('data.html'));
            $this->assertStringContainsString('&lt;b&gt;Draft&lt;/b&gt;', $response->json('data.html'));
        }

        $this->assertDatabaseCount('legals', 0);
    }

    public function test_it_requires_authentication(): void
    {
        $this->postJson('/api/v1/legals/preview/imprint')->assertUnauthorized();
    }

    public function test_it_requires_legal_permissions(): void
    {
        $owner = User::factory()->owner()->withGlobalPermissions([
            'legal_create' => false,
            'legal_edit' => false,
            'legal_delete' => false,
        ])->create();

        $this->actingAs($owner)
            ->postJson('/api/v1/legals/preview/imprint')
            ->assertForbidden();
    }

    public function test_it_rejects_invalid_languages_and_unsafe_links(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson('/api/v1/legals/preview/imprint', [
                'lang' => 'fr',
                'professional_rules_url' => 'javascript:alert(1)',
                'dispute_resolution_url' => 'javascript:alert(1)',
            ])->assertUnprocessable()
            ->assertJsonValidationErrors(['lang', 'professional_rules_url', 'dispute_resolution_url']);
    }
}
