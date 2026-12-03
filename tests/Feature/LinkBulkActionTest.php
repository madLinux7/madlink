<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Link;
use App\Models\Page;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class LinkBulkActionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Page $page;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->superadmin()->create();
        $this->page = Page::factory()->create(['slug' => 'my-page']);
        Storage::fake('public');
    }

    public function test_it_enables_and_disables_selected_links(): void
    {
        $visible = Link::factory()->for($this->page)->create(['is_visible' => true]);
        $hidden = Link::factory()->for($this->page)->hidden()->create();

        $this
            ->actingAs($this->user)
            ->postJson($this->bulkUrl(), [
                'action' => 'disable',
                'link_ids' => [$visible->id],
            ])
            ->assertOk()
            ->assertJsonPath('data.action', 'disable')
            ->assertJsonPath('data.links.0.id', $visible->id);

        $this->assertDatabaseHas('links', ['id' => $visible->id, 'is_visible' => false]);

        $this
            ->actingAs($this->user)
            ->postJson($this->bulkUrl(), [
                'action' => 'enable',
                'link_ids' => [$hidden->id],
            ])
            ->assertOk();

        $this->assertDatabaseHas('links', ['id' => $hidden->id, 'is_visible' => true]);
    }

    public function test_it_deletes_selected_links_and_keeps_library_thumbnails(): void
    {
        Storage::disk('local')->put('uploads/thumbnails/link/image.webp', 'thumbnail');
        app(\App\Services\MediaCatalogService::class)->register(
            $this->page->owner_user_id,
            'local',
            'uploads/thumbnails/link/image.webp',
        );
        $link = Link::factory()->for($this->page)->create([
            'thumbnail_path' => 'uploads/thumbnails/link/image.webp',
            'favicon_path' => 'uploads/favicons/shared-favicon.ico',
        ]);
        Storage::disk('local')->put($link->thumbnail_path, 'thumbnail');
        Storage::disk('public')->put($link->favicon_path, 'favicon');

        $this
            ->actingAs($this->user)
            ->postJson($this->bulkUrl(), [
                'action' => 'delete',
                'link_ids' => [$link->id],
            ])
            ->assertOk()
            ->assertJsonPath('data.action', 'delete')
            ->assertJsonCount(0, 'data.links');

        $this->assertModelMissing($link);
        Storage::disk('local')->assertExists('uploads/thumbnails/link/image.webp');
        Storage::disk('public')->assertExists('uploads/favicons/shared-favicon.ico');
    }

    public function test_it_rejects_links_from_another_page_without_mutation(): void
    {
        $ownLink = Link::factory()->for($this->page)->create();
        $foreignLink = Link::factory()->create();

        $this
            ->actingAs($this->user)
            ->postJson($this->bulkUrl(), [
                'action' => 'delete',
                'link_ids' => [$ownLink->id, $foreignLink->id],
            ])
            ->assertNotFound();

        $this->assertModelExists($ownLink);
        $this->assertModelExists($foreignLink);
    }

    public function test_it_validates_bulk_action_payloads(): void
    {
        $link = Link::factory()->for($this->page)->create();

        $this
            ->actingAs($this->user)
            ->postJson($this->bulkUrl(), [
                'action' => 'archive',
                'link_ids' => [$link->id, $link->id],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['action', 'link_ids.0']);
    }

    public function test_it_requires_link_write_permission(): void
    {
        $restrictedUser = User::factory()->create();
        $link = Link::factory()->for($this->page)->create();

        $this
            ->actingAs($restrictedUser)
            ->postJson($this->bulkUrl(), [
                'action' => 'delete',
                'link_ids' => [$link->id],
            ])
            ->assertForbidden();

        $this->assertModelExists($link);
    }

    public function test_it_requires_authentication(): void
    {
        $link = Link::factory()->for($this->page)->create();

        $this->postJson($this->bulkUrl(), [
            'action' => 'delete',
            'link_ids' => [$link->id],
        ])->assertUnauthorized();

        $this->assertModelExists($link);
    }

    private function bulkUrl(): string
    {
        return "/api/v1/pages/{$this->page->slug}/links/bulk";
    }
}
