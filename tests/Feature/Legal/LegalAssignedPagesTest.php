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

class LegalAssignedPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_reachable_pages_are_named_and_the_others_counted(): void
    {
        $owner = User::factory()->owner()->create();
        $own = Page::factory()->create(['owner_user_id' => $owner->id]);
        $foreign = Page::factory()->create(['owner_user_id' => User::factory()->owner()]);
        $legal = Legal::create(['type' => LegalType::Imprint, 'name' => 'Imprint']);
        $legal->pages()->attach([$own->id, $foreign->id]);
        $unused = Legal::create(['type' => LegalType::Imprint, 'name' => 'Unused']);

        Sanctum::actingAs($owner);
        $this->getJson('/api/v1/legals')->assertOk()->assertJsonCount(2, 'data');
        $this
            ->getJson("/api/v1/legals/{$legal->id}")
            ->assertOk()
            ->assertJsonPath('data.assigned_pages', [['id' => $own->id, 'slug' => $own->slug, 'title' => $own->title]])
            ->assertJsonPath('data.other_assigned_pages_count', 1);
        $this
            ->getJson("/api/v1/legals/{$unused->id}")
            ->assertJsonPath('data.assigned_pages', [])
            ->assertJsonPath('data.other_assigned_pages_count', 0);

        Sanctum::actingAs(User::factory()->superadmin()->create());
        $this
            ->getJson("/api/v1/legals/{$legal->id}")
            ->assertJsonCount(2, 'data.assigned_pages')
            ->assertJsonPath('data.other_assigned_pages_count', 0);
    }

    public function test_page_with_a_faulty_theme_counts_as_assigned(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id, 'theme' => 'removed-theme']);
        $legal = Legal::create(['type' => LegalType::Imprint, 'name' => 'Imprint']);
        $legal->pages()->attach($page->id);

        Sanctum::actingAs($owner);
        $this->getJson("/api/v1/legals/{$legal->id}")->assertOk()->assertJsonPath('data.assigned_pages.0.id', $page->id);
        $this->deleteJson("/api/v1/legals/{$legal->id}")->assertForbidden();

        Sanctum::actingAs(User::factory()->superadmin()->create());
        $this->deleteJson("/api/v1/legals/{$legal->id}")->assertUnprocessable()->assertJsonPath('errors.affected_page_ids', [$page->id]);
        $this
            ->deleteJson("/api/v1/legals/{$legal->id}", ['force' => true, 'affected_page_ids' => [$page->id]])
            ->assertOk();
    }
}
