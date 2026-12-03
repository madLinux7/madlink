<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Models\Link;
use App\Models\Page;
use App\Models\PageAccess;
use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class AggregatePagePermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_page_response_only_serializes_sections_the_account_can_read(): void
    {
        $user = User::factory()->create();
        $page = Page::factory()->create([
            'support_links' => [['platform' => 'paypal', 'url' => 'https://example.com/support']],
            'forward_utms' => true,
        ]);
        $link = Link::factory()->for($page)->hidden()->create(['url' => 'https://secret.example.com']);
        $this->access($user, $page, ['profile' => 'read']);
        Sanctum::actingAs($user);

        $response = $this
            ->getJson("/api/v1/pages/{$page->slug}")
            ->assertOk()
            ->assertJsonPath('data.title', $page->title)
            ->assertJsonMissingPath('data.theme')
            ->assertJsonMissingPath('data.support_links')
            ->assertJsonMissingPath('data.forward_utms')
            ->assertJsonMissingPath('data.links');

        $this->assertStringNotContainsString($link->url, $response->getContent());
    }

    public function test_profile_mutation_response_does_not_serialize_unreadable_link_data(): void
    {
        $user = User::factory()->create();
        $page = Page::factory()->create(['forward_utms' => true]);
        $link = Link::factory()->for($page)->hidden()->create(['url' => 'https://secret.example.com']);
        $this->access($user, $page, ['profile' => 'write']);
        Sanctum::actingAs($user);

        $response = $this
            ->putJson("/api/v1/pages/{$page->slug}", ['title' => 'Updated'])
            ->assertOk()
            ->assertJsonPath('data.title', 'Updated')
            ->assertJsonPath('data.permissions.links.read', false)
            ->assertJsonMissingPath('data.forward_utms')
            ->assertJsonMissingPath('data.links');

        $this->assertStringNotContainsString($link->url, $response->getContent());
    }

    public function test_link_section_is_serialized_when_the_account_can_read_links(): void
    {
        $user = User::factory()->create();
        $page = Page::factory()->create(['forward_utms' => true]);
        $link = Link::factory()->for($page)->create(['url' => 'https://allowed.example.com']);
        $this->access($user, $page, ['links' => 'read']);
        Sanctum::actingAs($user);

        $this
            ->getJson("/api/v1/pages/{$page->slug}")
            ->assertOk()
            ->assertJsonPath('data.forward_utms', true)
            ->assertJsonPath('data.links.0.id', $link->id)
            ->assertJsonPath('data.links.0.url', $link->url)
            ->assertJsonMissingPath('data.title')
            ->assertJsonMissingPath('data.theme')
            ->assertJsonMissingPath('data.support_links');
    }

    public function test_content_save_response_and_replay_use_current_section_read_permissions(): void
    {
        $user = User::factory()->create();
        $page = Page::factory()->create(['forward_utms' => true]);
        $link = Link::factory()->for($page)->create(['url' => 'https://secret.example.com']);
        $access = $this->access($user, $page, ['profile' => 'write', 'links' => 'read']);
        $key = (string) Str::ulid();
        $payload = ['revisions' => ['profile' => 0], 'profile' => ['title' => 'Updated']];
        Sanctum::actingAs($user);

        $this
            ->withHeader('Idempotency-Key', $key)
            ->patchJson("/api/v1/pages/{$page->slug}/content", $payload)
            ->assertOk()
            ->assertJsonPath('data.links.0.url', $link->url);

        $page->update(['title' => 'Changed after initial response']);
        $access->update(['links' => 'none', 'design' => 'read']);

        $response = $this
            ->withHeader('Idempotency-Key', $key)
            ->patchJson("/api/v1/pages/{$page->slug}/content", $payload)
            ->assertOk()
            ->assertJsonPath('data.title', 'Updated')
            ->assertJsonPath('data.permissions.design.read', true)
            ->assertJsonPath('data.permissions.links.read', false)
            ->assertJsonMissingPath('data.theme')
            ->assertJsonMissingPath('data.forward_utms')
            ->assertJsonMissingPath('data.links');

        $this->assertStringNotContainsString($link->url, $response->getContent());
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function access(User $user, Page $page, array $overrides): PageAccess
    {
        return PageAccess::create([
            'user_id' => $user->id,
            'page_id' => $page->id,
            ...$overrides,
        ]);
    }
}
