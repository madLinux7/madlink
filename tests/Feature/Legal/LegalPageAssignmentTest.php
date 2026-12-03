<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Enums\LegalType;
use App\Models\Legal;
use App\Models\Page;
use App\Models\PageAccess;
use App\Models\User;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class LegalPageAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Page $page;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->withGlobalPermissions(['legal_edit' => true])->create();
        $this->page = Page::factory()->create(['slug' => 'test-page']);
        PageAccess::create(['user_id' => $this->user->id, 'page_id' => $this->page->id, 'profile' => 'read']);
    }

    public function test_assigns_legal_to_page(): void
    {
        $legal = Legal::create([
            'type' => LegalType::Imprint,
            'company' => 'Co',
        ]);

        $response = $this->actingAs($this->user)
            ->postJson("/api/v1/pages/{$this->page->slug}/legals/{$legal->id}/assign");

        $response->assertOk();
        $this->assertTrue($this->page->legals()->where('legals.id', $legal->id)->exists());
    }

    public function test_page_assignment_returns_all_types_keyed(): void
    {
        $imprint = Legal::create([
            'type' => LegalType::Imprint,
            'company' => 'Co',
        ]);
        $privacy = Legal::create([
            'type' => LegalType::PrivacyPolicy,
            'privacy_config' => ['company' => 'X'],
        ]);

        $this->page->legals()->attach([$imprint->id, $privacy->id]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/v1/pages/{$this->page->slug}/legal");

        $response
            ->assertOk()
            ->assertJsonPath('data.imprint.company', 'Co')
            ->assertJsonPath('data.privacy_policy.type', 'privacy_policy');
    }

    public function test_one_per_type_constraint(): void
    {
        $first = Legal::create([
            'type' => LegalType::Imprint,
            'company' => 'First',
        ]);
        $second = Legal::create([
            'type' => LegalType::Imprint,
            'company' => 'Second',
        ]);

        $this
            ->actingAs($this->user)
            ->postJson("/api/v1/pages/{$this->page->slug}/legals/{$first->id}/assign")
            ->assertOk();

        $this
            ->actingAs($this->user)
            ->postJson("/api/v1/pages/{$this->page->slug}/legals/{$second->id}/assign")
            ->assertOk();

        // Second assignment replaces the first; only one imprint remains attached.
        $this->assertSame(1, $this->page->legals()->where('type', 'imprint')->count());
        $this->assertSame('Second', $this->page->legals()->first()?->company);
    }

    public function test_different_types_can_coexist(): void
    {
        $imprint = Legal::create([
            'type' => LegalType::Imprint,
            'company' => 'Co',
        ]);
        $tos = Legal::create([
            'type' => LegalType::TermsOfService,
            'content_markdown' => '# AGB',
        ]);

        $this
            ->actingAs($this->user)
            ->postJson("/api/v1/pages/{$this->page->slug}/legals/{$imprint->id}/assign")
            ->assertOk();
        $this
            ->actingAs($this->user)
            ->postJson("/api/v1/pages/{$this->page->slug}/legals/{$tos->id}/assign")
            ->assertOk();

        $this->assertSame(2, $this->page->legals()->count());
    }

    public function test_unassign_removes_legal(): void
    {
        $legal = Legal::create([
            'type' => LegalType::Imprint,
            'company' => 'Co',
        ]);
        $this->page->legals()->attach($legal->id);

        $this
            ->actingAs($this->user)
            ->deleteJson("/api/v1/pages/{$this->page->slug}/legals/{$legal->id}/assign")
            ->assertOk();

        $this->assertFalse($this->page->legals()->where('legals.id', $legal->id)->exists());
    }

    public function test_global_legal_access_does_not_grant_access_to_unassigned_pages(): void
    {
        $otherPage = Page::factory()->create(['slug' => 'other-page']);
        $legal = Legal::create([
            'type' => LegalType::Imprint,
            'company' => 'Co',
        ]);

        $this
            ->actingAs($this->user)
            ->postJson("/api/v1/pages/{$otherPage->slug}/legals/{$legal->id}/assign")
            ->assertForbidden();
    }

    public function test_bulk_sync_rejects_multiple_configs_of_the_same_type(): void
    {
        $first = Legal::create([
            'type' => LegalType::Imprint,
            'company' => 'First',
        ]);
        $second = Legal::create([
            'type' => LegalType::Imprint,
            'company' => 'Second',
        ]);

        $this
            ->actingAs($this->user)
            ->postJson("/api/v1/pages/{$this->page->slug}/legals/sync", [
                'legal_ids' => [$first->id, $second->id],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('legal_ids');

        $this->assertDatabaseCount('page_legal_map', 0);
    }

    public function test_assign_capability_exposes_every_installation_legal_for_assignment(): void
    {
        $legal = Legal::create([
            'type' => LegalType::Imprint,
            'company' => 'Foreign',
        ]);

        $this
            ->actingAs($this->user)
            ->postJson("/api/v1/pages/{$this->page->slug}/legals/sync", [
                'legal_ids' => [$legal->id],
            ])
            ->assertOk();

        $this->assertDatabaseCount('page_legal_map', 1);
    }
}
