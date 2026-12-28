<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Models\Legal;
use App\Models\Link;
use App\Models\Media;
use App\Models\Page;
use App\Models\PageAccess;
use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class PermissionMatrixTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string, string, int}>
     */
    public static function scopeMatrix(): array
    {
        return [
            'profile read permits GET but not mutation' => ['profile', 'read', 'title', 403],
            'profile write permits mutation' => ['profile', 'write', 'title', 200],
            'design read permits GET but not mutation' => ['design', 'read', 'theme', 403],
            'design write permits mutation' => ['design', 'write', 'theme', 200],
            'support read permits GET but not mutation' => ['support', 'read', 'support_links', 403],
            'support write permits mutation' => ['support', 'write', 'support_links', 200],
        ];
    }

    #[DataProvider('scopeMatrix')]
    public function test_page_scope_matrix(
        string $scope,
        string $level,
        string $field,
        int $expectedStatus,
    ): void {
        $user = User::factory()->create();
        $page = Page::factory()->create();
        $access = $this->access($user, $page);
        $access->update([$scope => $level]);
        Sanctum::actingAs($user);

        $this->getJson("/api/v1/pages/{$page->slug}")->assertOk();

        $value = match ($field) {
            'title' => 'Changed',
            'theme' => 'aviditas',
            default => [],
        };

        $this->putJson("/api/v1/pages/{$page->slug}", [$field => $value])
            ->assertStatus($expectedStatus);
    }

    /**
     * @return array<string, array{array<string, mixed>, bool}>
     */
    public static function previewMatrix(): array
    {
        return [
            'profile read opens the preview' => [['profile' => 'read'], true],
            'design read opens the preview' => [['design' => 'read'], true],
            'links read opens the preview' => [['links' => 'read'], true],
            'support read opens the preview' => [['support' => 'read'], true],
            'media read opens the preview' => [['media' => 'read'], true],
            'analytics read alone is denied' => [['analytics' => 'read'], false],
            'slug change alone is denied' => [['can_change_slug' => true], false],
            'a grant without any right is denied' => [[], false],
        ];
    }

    /**
     * @param  array<string, mixed>  $grant
     */
    #[DataProvider('previewMatrix')]
    public function test_preview_requires_read_access_to_content_or_media(array $grant, bool $canPreview): void
    {
        $user = User::factory()->create();
        $page = Page::factory()->create(['is_published' => true]);
        $this->access($user, $page, $grant);
        $this->actingAs($user);
        $expectedStatus = $canPreview ? 200 : 403;

        $this->get("/preview/{$page->slug}")->assertStatus($expectedStatus);
        $this
            ->postJson("/api/v1/pages/{$page->slug}/preview/render", ['revision' => 1])
            ->assertStatus($expectedStatus);
        $this
            ->getJson("/api/v1/pages/{$page->slug}")
            ->assertOk()
            ->assertJsonPath('data.permissions.preview', $canPreview);
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function mediaSlotMatrix(): array
    {
        return [
            'media read keeps every slot unchanged' => ['read', 403],
            'media write detaches every slot' => ['write', 200],
        ];
    }

    #[DataProvider('mediaSlotMatrix')]
    public function test_detaching_a_media_slot_requires_media_write(string $level, int $expectedStatus): void
    {
        $owner = User::factory()->owner()->create();
        $user = User::factory()->employee($owner)->create();
        foreach (['profile.webp', 'background.webp', 'thumbnail.webp'] as $path) {
            Media::query()->create([
                'account_owner_id' => $owner->id,
                'mime_type' => 'image/webp',
                'display_name' => $path,
                'path' => $path,
                'disk' => 'local',
                'bytes' => 10,
            ]);
        }
        $page = Page::factory()->create([
            'owner_user_id' => $owner->id,
            'image_path' => 'profile.webp',
            'background_path' => 'background.webp',
        ]);
        $link = Link::factory()->for($page)->create(['thumbnail_path' => 'thumbnail.webp']);
        $this->access($user, $page, ['media' => $level]);
        Sanctum::actingAs($user);
        $base = "/api/v1/pages/{$page->slug}";

        $this
            ->getJson($base)
            ->assertOk()
            ->assertJsonPath('data.permissions.media.read', true)
            ->assertJsonPath('data.permissions.media.write', $level === 'write');
        foreach ([
            'profile' => ['image_asset_key' => null],
            'design' => ['background_asset_key' => null],
            'links' => ['items' => [['id' => $link->id, 'thumbnail_asset_key' => null]]],
        ] as $domain => $input) {
            $page->refresh();
            $this
                ->withHeader('Idempotency-Key', (string) Str::ulid())
                ->patchJson($base.'/content', [
                    'revisions' => [$domain => $page->{$domain.'_revision'}],
                    $domain => $input,
                ])
                ->assertStatus($expectedStatus);
        }
        foreach (['profile-image', 'og-image', 'background', 'link-thumbnail'] as $slot) {
            $this
                ->deleteJson("{$base}/images/{$slot}", [
                    'revisions' => $page->fresh()?->revisions(),
                    ...($slot === 'link-thumbnail' ? ['link_id' => $link->id] : []),
                ])
                ->assertStatus($expectedStatus);
        }
        $this->deleteJson("{$base}/links/{$link->id}/thumbnail")->assertStatus($expectedStatus);

        $detached = $level === 'write';
        $this->assertSame($detached ? null : 'profile.webp', $page->fresh()?->image_path);
        $this->assertSame($detached ? null : 'background.webp', $page->fresh()?->background_path);
        $this->assertSame($detached ? null : 'thumbnail.webp', $link->fresh()?->thumbnail_path);
    }

    /** @return array<string, array{string}> */
    public static function mediaAccessWithoutWrite(): array
    {
        return ['without media access' => ['none'], 'with media read' => ['read']];
    }

    #[DataProvider('mediaAccessWithoutWrite')]
    public function test_profile_writer_without_media_write_saves_text_and_detaches_only_the_share_image(
        string $mediaAccess,
    ): void {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $employee = User::factory()->employee($owner)->create();
        $this->access($employee, $page, ['profile' => 'write', 'media' => $mediaAccess]);
        $base = "/api/v1/pages/{$page->slug}";
        $this->actingAs($employee);
        $save = function (array $profile) use ($base, $page) {
            $page->refresh();

            return $this
                ->withHeader('Idempotency-Key', (string) Str::ulid())
                ->patchJson($base.'/content', [
                    'revisions' => ['profile' => $page->profile_revision],
                    'profile' => $profile,
                ]);
        };

        $save(['title' => 'Allowed'])->assertOk();
        $save(['title' => 'Allowed', 'og_image_asset_key' => null])->assertOk();
        $save(['title' => 'Blocked', 'image_asset_key' => null])->assertForbidden();
        $save(['title' => 'Blocked', 'og_image_asset_key' => (string) Str::ulid()])->assertForbidden();
        $this->assertSame('Allowed', $page->fresh()?->title);
    }

    #[DataProvider('mediaAccessWithoutWrite')]
    public function test_link_writer_without_media_write_saves_links_only_without_thumbnail_keys(
        string $mediaAccess,
    ): void {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        Media::query()->create([
            'account_owner_id' => $owner->id,
            'mime_type' => 'image/webp',
            'display_name' => 'thumbnail.webp',
            'path' => 'thumbnail.webp',
            'disk' => 'local',
            'bytes' => 10,
        ]);
        $link = Link::factory()->for($page)->create(['thumbnail_path' => 'thumbnail.webp']);
        $employee = User::factory()->employee($owner)->create();
        $this->access($employee, $page, ['links' => 'write', 'media' => $mediaAccess]);
        $base = "/api/v1/pages/{$page->slug}";
        $this->actingAs($employee);
        $existing = ['id' => $link->id, 'title' => 'Existing', 'url' => 'https://example.com/existing'];
        $created = ['client_key' => 'new-link', 'title' => 'Created', 'url' => 'https://example.com/created'];
        $save = function (array $items) use ($base, $page) {
            $page->refresh();

            return $this
                ->withHeader('Idempotency-Key', (string) Str::ulid())
                ->patchJson($base.'/content', [
                    'revisions' => ['links' => $page->links_revision],
                    'links' => ['items' => $items],
                ]);
        };

        foreach (['thumbnail_path', 'favicon_path'] as $storageField) {
            $save([[...$existing, $storageField => null]])->assertUnprocessable();
        }
        $this->assertSame('thumbnail.webp', $link->fresh()?->thumbnail_path);

        $save([$existing, $created])->assertOk();
        $this->assertSame(2, $page->links()->count());
        $saved = $page->links()->where('title', 'Created')->firstOrFail();
        $save([
            $existing,
            ['id' => $saved->id, 'title' => 'Created', 'url' => $saved->url, 'thumbnail_asset_key' => null],
        ])->assertForbidden();
        $this->postJson($base.'/preview/render', [
            'revision' => 1,
            'link_delta' => [
                'base_revision' => $page->fresh()?->links_revision,
                'creates' => [[...$created, 'client_key' => 'preview-link', 'thumbnail_asset_key' => null]],
            ],
        ])->assertForbidden();
        $this->postJson($base.'/preview/render', [
            'revision' => 1,
            'link_delta' => [
                'base_revision' => $page->fresh()?->links_revision,
                'patches' => ['same' => ['id' => $link->id, 'thumbnail_asset_key' => null]],
                'creates' => ['same' => [...$created, 'client_key' => 'preview-link']],
            ],
        ])->assertForbidden();
        $this->postJson($base.'/preview/render', [
            'revision' => 1,
            'link_delta' => [
                'base_revision' => $page->fresh()?->links_revision,
                'creates' => [[...$created, 'client_key' => 'preview-link']],
            ],
        ])->assertOk();
    }

    public function test_owner_and_superadmin_preview_while_other_accounts_are_rejected(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id, 'is_published' => true]);
        $foreignOwner = User::factory()->owner()->create();

        foreach ([$owner, User::factory()->superadmin()->create()] as $user) {
            $this->actingAs($user)->get("/preview/{$page->slug}")->assertOk();
            $this
                ->actingAs($user)
                ->postJson("/api/v1/pages/{$page->slug}/preview/render", ['revision' => 1])
                ->assertOk();
            $this
                ->actingAs($user)
                ->getJson("/api/v1/pages/{$page->slug}")
                ->assertJsonPath('data.permissions.preview', true);
        }

        $this->actingAs($foreignOwner)->get("/preview/{$page->slug}")->assertForbidden();
        $this
            ->actingAs($foreignOwner)
            ->postJson("/api/v1/pages/{$page->slug}/preview/render", ['revision' => 1])
            ->assertForbidden();
    }

    public function test_slug_permission_is_independent_from_profile_write(): void
    {
        $user = User::factory()->create();
        $page = Page::factory()->create(['slug' => 'before']);
        $access = $this->access($user, $page, ['profile' => 'write']);
        Sanctum::actingAs($user);

        $this->putJson('/api/v1/pages/before', ['slug' => 'blocked'])
            ->assertForbidden();

        $access->update(['can_change_slug' => true]);

        $this
            ->putJson('/api/v1/pages/before', ['slug' => 'allowed'])
            ->assertOk()
            ->assertJsonPath('data.slug', 'allowed');
    }

    public function test_restricted_accounts_cannot_create_or_delete_pages(): void
    {
        $user = User::factory()->create();
        $page = Page::factory()->create();
        $this->access($user, $page, ['profile' => 'write']);
        Page::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/pages', ['slug' => 'forbidden'])->assertForbidden();
        $this->deleteJson("/api/v1/pages/{$page->slug}")->assertForbidden();
    }

    public function test_read_only_link_scope_blocks_link_mutation(): void
    {
        $user = User::factory()->create();
        $page = Page::factory()->create();
        $this->access($user, $page, ['links' => 'read']);
        Sanctum::actingAs($user);

        $this->getJson("/api/v1/pages/{$page->slug}/links")->assertOk();
        $this->postJson("/api/v1/pages/{$page->slug}/links", [
            'title' => 'Blocked',
            'url' => 'https://example.com',
        ])->assertForbidden();
    }

    public function test_global_legal_edit_updates_shared_legal_without_page_grants(): void
    {
        $user = User::factory()->withGlobalPermissions([
            'legal_create' => false,
            'legal_edit' => true,
            'legal_delete' => false,
        ])->create();
        $firstPage = Page::factory()->create();
        $secondPage = Page::factory()->create();
        $legal = Legal::create([
            'name' => 'Shared',
            'type' => 'imprint',
            'company' => 'Before',
        ]);
        $legal->pages()->attach([$firstPage->id, $secondPage->id]);
        Sanctum::actingAs($user);

        $this
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.navigation.legal', true);

        $this->putJson("/api/v1/legals/{$legal->id}", [
            'name' => 'Shared',
            'company' => 'Allowed',
        ])->assertOk();
    }

    public function test_without_global_legal_access_an_account_cannot_view_or_assign_legal_configs(): void
    {
        $user = User::factory()->withGlobalPermissions([
            'legal_create' => false,
            'legal_edit' => false,
            'legal_delete' => false,
        ])->create();
        $page = Page::factory()->create();
        $legal = Legal::create([
            'name' => 'Catalog entry',
            'type' => 'imprint',
            'company' => 'Company',
        ]);
        Sanctum::actingAs($user);

        $this
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.navigation.legal', false);
        $this->getJson("/api/v1/legals/{$legal->id}")->assertForbidden();
        $this->getJson("/api/v1/pages/{$page->slug}/legal-options")
            ->assertForbidden();
    }

    public function test_assigned_legal_delete_is_restricted_and_superadmin_force_requires_exact_pages(): void
    {
        $page = Page::factory()->create();
        $legal = Legal::create([
            'name' => 'Assigned',
            'type' => 'imprint',
            'company' => 'Company',
        ]);
        $legal->pages()->attach($page);

        $restricted = User::factory()->withGlobalPermissions([
            'legal_create' => false,
            'legal_edit' => false,
            'legal_delete' => true,
        ])->create();
        Sanctum::actingAs($restricted);
        $this->deleteJson("/api/v1/legals/{$legal->id}")->assertForbidden();

        $superadmin = User::factory()->superadmin()->create();
        Sanctum::actingAs($superadmin);
        $this
            ->deleteJson("/api/v1/legals/{$legal->id}")
            ->assertUnprocessable()
            ->assertJsonPath('errors.affected_page_ids.0', $page->id);

        $this->deleteJson("/api/v1/legals/{$legal->id}", [
            'force' => true,
            'affected_page_ids' => [$page->id],
        ])->assertOk();

        $this->assertDatabaseMissing('legals', ['id' => $legal->id]);
        $this->assertDatabaseCount('page_legal_map', 0);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function access(User $user, Page $page, array $overrides = []): PageAccess
    {
        return PageAccess::create([
            'user_id' => $user->id,
            'page_id' => $page->id,
            ...$overrides,
        ]);
    }
}
