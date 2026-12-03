<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Models\Link;
use App\Models\Page;
use App\Models\PageAccess;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PageUpdateAuthorizationTest extends TestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
    }

    /** @param array<string, mixed> $payload */
    #[DataProvider('unauthorizedPayloads')]
    public function test_unassigned_accounts_cannot_read_pages_through_updates(bool $published, array $payload): void
    {
        $user = User::factory()->create();
        $page = Page::factory()->create(['is_published' => $published, 'title' => 'Confidential page']);
        $link = Link::factory()->for($page)->create([
            'is_visible' => false,
            'url' => 'https://example.invalid/private-link',
        ]);
        PageAccess::create([
            'user_id' => $user->id,
            'page_id' => Page::factory()->create()->id,
            'profile' => 'write',
        ]);
        $originalPage = $page->fresh()->getRawOriginal();

        $this
            ->actingAs($user)
            ->putJson("/api/v1/pages/{$page->slug}", $payload)
            ->assertForbidden()
            ->assertJsonPath('data', null)
            ->assertDontSee($page->title)
            ->assertDontSee($link->url, false);

        $this->assertSame($originalPage, $page->fresh()->getRawOriginal());
    }

    /** @return array<string, array{bool, array<string, mixed>}> */
    public static function unauthorizedPayloads(): array
    {
        return [
            'empty published page update' => [true, []],
            'empty unpublished page update' => [false, []],
            'unknown field on published page' => [true, ['unknown' => true]],
            'unknown field on unpublished page' => [false, ['unknown' => true]],
        ];
    }

    public function test_unauthenticated_updates_are_rejected(): void
    {
        $page = Page::factory()->create();

        $this->putJson("/api/v1/pages/{$page->slug}", [])->assertUnauthorized();
    }

    public function test_assigned_profile_writers_can_update_the_profile_but_not_design(): void
    {
        $user = User::factory()->create();
        $page = Page::factory()->create();
        PageAccess::create(['user_id' => $user->id, 'page_id' => $page->id, 'profile' => 'write']);

        $this
            ->actingAs($user)
            ->putJson("/api/v1/pages/{$page->slug}", ['title' => 'Allowed'])
            ->assertOk()
            ->assertJsonPath('data.title', 'Allowed');
        $this->putJson("/api/v1/pages/{$page->slug}", [
            'title' => 'Must not persist',
            'custom_css' => 'a { color: red; }',
        ])->assertForbidden();

        $this->assertSame('Allowed', $page->fresh()?->title);
        $this->assertNull($page->fresh()?->custom_css);
    }

    public function test_assigned_readers_cannot_write_profile_fields(): void
    {
        $user = User::factory()->create();
        $page = Page::factory()->create();
        PageAccess::create(['user_id' => $user->id, 'page_id' => $page->id, 'profile' => 'read']);

        $this->actingAs($user)->putJson("/api/v1/pages/{$page->slug}", ['title' => 'Denied'])->assertForbidden();
        $this->assertSame($page->title, $page->fresh()?->title);
    }

    public function test_slug_only_permission_remains_independent_of_profile_write(): void
    {
        $user = User::factory()->create();
        $page = Page::factory()->create();
        PageAccess::create(['user_id' => $user->id, 'page_id' => $page->id, 'can_change_slug' => true]);

        $this
            ->actingAs($user)
            ->putJson("/api/v1/pages/{$page->slug}", ['slug' => 'renamed-page'])
            ->assertOk()
            ->assertJsonPath('data.slug', 'renamed-page');
        $this->putJson('/api/v1/pages/renamed-page', ['title' => 'Denied'])->assertForbidden();
    }

    public function test_superadmins_can_update_pages_without_an_assignment(): void
    {
        $page = Page::factory()->create();

        $this
            ->actingAs(User::factory()->superadmin()->create())
            ->putJson("/api/v1/pages/{$page->slug}", ['title' => 'Admin update'])
            ->assertOk()
            ->assertJsonPath('data.title', 'Admin update');
    }
}
