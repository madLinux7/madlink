<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Media;
use App\Models\Page;
use App\Models\PageAccess;
use App\Models\TemporaryAsset;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mockery;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class AccountMediaExplorerTest extends TestCase
{
    use RefreshDatabase;

    private function medium(User $owner, int $bytes = 10): Media
    {
        return Media::query()->create([
            'account_owner_id' => $owner->id,
            'disk' => 'local',
            'path' => 'uploads/'.$owner->id.'/'.(string) Str::ulid().'.png',
            'display_name' => 'example.png',
            'mime_type' => 'image/png',
            'bytes' => $bytes,
        ]);
    }

    public function test_summary_counts_each_file_once_and_tabs_include_normalized_usages(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $background = $this->medium($owner, 20);
        $background->usages()->create(['page_id' => $page->id, 'kind' => 'background', 'slot' => 'a']);
        $background->usages()->create(['page_id' => $page->id, 'kind' => 'profile-background', 'slot' => 'b']);
        $multiple = $this->medium($owner, 30);
        $multiple->usages()->create(['page_id' => $page->id, 'kind' => 'profile-image', 'slot' => 'c']);
        $multiple->usages()->create(['page_id' => $page->id, 'kind' => 'profile-background', 'slot' => 'd']);
        $reserved = $this->medium($owner, 40);
        TemporaryAsset::query()->create([
            'account_owner_id' => $owner->id,
            'user_id' => $owner->id,
            'page_id' => $page->id,
            'media_id' => $reserved->id,
            'kind' => 'background',
            'key' => 'reservation',
            'disk' => 'local',
            'path' => $reserved->path,
            'reserved_bytes' => 0,
            'expires_at' => now()->addDay(),
        ]);
        TemporaryAsset::query()->create([
            'account_owner_id' => $owner->id,
            'page_id' => $page->id,
            'kind' => 'background',
            'key' => 'upload',
            'disk' => 'local',
            'path' => 'tmp/file',
            'reserved_bytes' => 7,
            'expires_at' => now()->addDay(),
        ]);
        $pending = $this->medium($owner, 50);
        $pending->update(['pending_deletion_at' => now()]);
        $this
            ->actingAs($owner)
            ->getJson('/api/v1/account/media/summary')
            ->assertOk()
            ->assertJsonPath('data.quota.usage', 147)
            ->assertJsonPath('data.quota.reserved', 7)
            ->assertJsonPath('data.pending_bytes', 50)
            ->assertJsonPath('data.categories.background', 20)
            ->assertJsonPath('data.categories.multiple', 30)
            ->assertJsonPath('data.categories.unused', 40);
        $this->getJson('/api/v1/account/media?category=background')->assertOk()->assertJsonCount(2, 'data.items');
        $this
            ->getJson('/api/v1/account/media?category=multiple')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $multiple->id);
        $this->getJson('/api/v1/account/media?category=unused')->assertOk()->assertJsonCount(0, 'data.items');
        $this
            ->getJson('/api/v1/account/media/'.$background->id)
            ->assertOk()
            ->assertJsonPath('data.category', 'background');
    }

    public function test_unused_snapshot_handles_large_libraries_and_never_deletes_parallel_uploads_or_new_uses(): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $ids = [];
        for ($i = 0; $i < 101; $i++) {
            $ids[] = $this->medium($owner)->id;
        }
        $base = '/api/v1/account/media';
        $preview = $this
            ->actingAs($owner)
            ->postJson($base.'/unused-preview')
            ->assertOk()
            ->assertJsonCount(101, 'data.items')
            ->assertJsonPath('data.count', 101)
            ->assertJsonPath('data.total_bytes', 1010)
            ->json('data');
        $parallel = $this->medium($owner);
        $this
            ->deleteJson($base, ['ids' => $ids, 'confirmation' => $preview['confirmation']])
            ->assertOk()
            ->assertJsonPath('data.pending', []);
        $this
            ->getJson($base)
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.id', $parallel->id);
        $preview = $this
            ->postJson($base.'/unused-preview')
            ->assertOk()
            ->json('data');
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $parallel->usages()->create(['page_id' => $page->id, 'kind' => 'profile-image', 'slot' => 'new-use']);
        $this->deleteJson($base, [
            'ids' => [$parallel->id],
            'confirmation' => $preview['confirmation'],
        ])->assertConflict();
        $this->getJson($base.'/'.$parallel->id)->assertOk();
        $this
            ->postJson($base.'/unused-preview')
            ->assertOk()
            ->assertJsonPath('data.count', 0)
            ->assertJsonPath('data.total_bytes', 0);
    }

    public function test_employee_sees_account_library_without_inaccessible_page_identifiers_and_files_require_current_rights(): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $employee = User::factory()->employee($owner)->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id, 'is_published' => false]);
        $hidden = Page::factory()->create(['owner_user_id' => $owner->id]);
        $grant = PageAccess::query()->create([
            'page_id' => $page->id,
            'user_id' => $employee->id,
            'media' => 'read',
            'links' => 'read',
        ]);
        PageAccess::query()->create(['page_id' => $hidden->id, 'user_id' => $employee->id]);
        $media = $this->medium($owner);
        Storage::disk('local')->put($media->path, 'image-bytes');
        $media->usages()->create(['page_id' => $page->id, 'kind' => 'profile-image', 'slot' => 'visible']);
        $media->usages()->create(['page_id' => $hidden->id, 'kind' => 'background', 'slot' => 'hidden']);
        $base = '/api/v1/account/media';
        $this
            ->actingAs($employee)
            ->getJson($base.'/'.$media->id)
            ->assertOk()
            ->assertJsonPath('data.category', 'multiple')
            ->assertJsonPath('data.can_delete', false)
            ->assertJsonCount(1, 'data.usages')
            ->assertJsonPath('data.usages.0.page_id', $page->id)
            ->assertJsonPath('data.usages.0.public_url', null)
            ->assertJsonPath('data.usages.0.editor_url', '/dashboard/'.$page->slug.'/links')
            ->assertDontSee($hidden->id)
            ->assertDontSee($hidden->slug);
        $this->get($base.'/'.$media->id.'/file')->assertOk()->assertHeader(
            'Cache-Control',
            'max-age=0, no-store, private',
        );
        $this->postJson($base.'/unused-preview')->assertForbidden();
        $grant->update(['media' => 'write']);
        $this->postJson($base.'/deletion-preview', ['ids' => [$media->id]])->assertForbidden();
        $this->postJson($base.'/unused-preview')->assertOk();
        $foreign = $this->medium(User::factory()->owner()->create());
        $this->getJson($base.'/'.$foreign->id)->assertNotFound();
        $this->getJson($base.'/'.$foreign->id.'/file')->assertNotFound();
        $grant->update(['media' => 'none']);
        $this->getJson($base)->assertForbidden();
        $this->getJson($base.'/summary')->assertForbidden();
        $this->getJson($base.'/'.$media->id.'/file')->assertForbidden();
    }

    public function test_confirmed_account_deletion_preserves_failures_as_pending_and_rejects_new_draft_reservations(): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $blocked = $this->medium($owner);
        $base = '/api/v1/account/media';
        $preview = $this
            ->actingAs($owner)
            ->postJson($base.'/unused-preview')
            ->assertOk()
            ->json('data');
        $reservation = TemporaryAsset::query()->create([
            'account_owner_id' => $owner->id,
            'user_id' => $owner->id,
            'page_id' => $page->id,
            'media_id' => $blocked->id,
            'kind' => 'background',
            'key' => 'reserved',
            'disk' => 'local',
            'path' => $blocked->path,
            'expires_at' => now()->addDay(),
        ]);
        $this->deleteJson($base, [
            'ids' => [$blocked->id],
            'confirmation' => $preview['confirmation'],
        ])->assertConflict();
        $this
            ->postJson($base.'/unused-preview')
            ->assertOk()
            ->assertJsonPath('data.count', 0);
        $reservation->update(['expires_at' => now()->subMinute()]);
        $failed = $this->medium($owner, 20);
        Storage::disk('local')->put($failed->path, 'kept');
        $preview = $this
            ->postJson($base.'/deletion-preview', ['ids' => [$blocked->id, $failed->id]])
            ->assertOk()
            ->json('data');
        $disk = Storage::disk('local');
        $mock = Mockery::mock($disk)->makePartial();
        $mock->shouldReceive('delete')->with($failed->path)->andReturnFalse();
        Storage::set('local', $mock);
        $this
            ->deleteJson($base, ['ids' => [$blocked->id, $failed->id], 'confirmation' => $preview['confirmation']])
            ->assertOk()
            ->assertJsonPath('data.pending', [$failed->id]);
        $this
            ->getJson($base.'/summary')
            ->assertOk()
            ->assertJsonPath('data.pending_bytes', 20)
            ->assertJsonPath('data.quota.usage', 20);
        $this->getJson($base)->assertOk()->assertJsonCount(0, 'data.items');
        Storage::set('local', $disk);
        $this->artisan('temporary-assets:sweep')->assertSuccessful();
        $this
            ->getJson($base.'/summary')
            ->assertOk()
            ->assertJsonPath('data.pending_bytes', 0)
            ->assertJsonPath('data.quota.usage', 0);
    }

    public function test_account_file_delivery_supports_video_range_requests_and_empty_unused_confirmation(): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $base = '/api/v1/account/media';
        $empty = $this
            ->actingAs($owner)
            ->postJson($base.'/unused-preview')
            ->assertOk()
            ->json('data');
        $this
            ->deleteJson($base, ['ids' => [], 'confirmation' => $empty['confirmation']])
            ->assertOk()
            ->assertJsonPath('data.pending', []);
        $media = $this->medium($owner);
        $media->update(['mime_type' => 'video/mp4']);
        Storage::disk('local')->put($media->path, file_get_contents(base_path('tests/Fixtures/background.mp4')));
        $this
            ->getJson($base.'/'.$media->id)
            ->assertOk()
            ->assertJsonPath('data.url', $base.'/'.$media->id.'/file');
        $this
            ->withHeader('Range', 'bytes=0-15')
            ->get($base.'/'.$media->id.'/file')
            ->assertStatus(206)
            ->assertHeader('Content-Type', 'video/mp4');
        $foreign = $this->medium(User::factory()->owner()->create());
        $this->postJson($base.'/deletion-preview', ['ids' => [$foreign->id]])->assertNotFound();
        $this->postJson($base.'/deletion-preview', ['ids' => [$media->id, $media->id]])->assertUnprocessable();
        $this->deleteJson($base, ['ids' => [$media->id]])->assertUnprocessable();
    }

    public function test_used_account_deletion_requires_a_current_revision_snapshot_and_applies_editor_fallbacks(): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $media = $this->medium($owner);
        Storage::disk('local')->put($media->path, 'image');
        $page = Page::factory()->create([
            'owner_user_id' => $owner->id,
            'image_path' => $media->path,
            'theme_config' => ['background' => 'profile_pic'],
        ]);
        $base = '/api/v1/account/media';
        $preview = $this
            ->actingAs($owner)
            ->postJson($base.'/deletion-preview', ['ids' => [$media->id]])
            ->assertOk()
            ->assertJsonCount(1, 'data.items.0.pages')
            ->json('data');
        $page->increment('profile_revision');
        $this->deleteJson($base, ['ids' => [$media->id], 'confirmation' => $preview['confirmation']])->assertConflict();
        $preview = $this
            ->postJson($base.'/deletion-preview', ['ids' => [$media->id]])
            ->assertOk()
            ->json('data');
        $this
            ->deleteJson($base, ['ids' => [$media->id], 'confirmation' => $preview['confirmation']])
            ->assertOk()
            ->assertJsonPath('data.pending', []);
        $this
            ->getJson('/api/v1/pages/'.$page->slug)
            ->assertOk()
            ->assertJsonPath('data.image_url', null)
            ->assertJsonPath('data.theme_config.background', 'gradient')
            ->assertJsonPath('data.revisions.profile', 2)
            ->assertJsonPath('data.revisions.design', 1);
        $this->getJson($base.'/'.$media->id)->assertNotFound();
    }

    public function test_single_kind_repeated_usages_and_remaining_category_filters_keep_exact_byte_totals(): void
    {
        $owner = User::factory()
            ->owner()
            ->create(['quota_overrides' => ['storage_bytes' => ['mode' => 'custom', 'value' => 5]]]);
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $other = Page::factory()->create(['owner_user_id' => $owner->id]);
        foreach (['profile-image' => 10, 'link-thumbnail' => 20, 'og-image' => 30] as $kind => $bytes) {
            $media = $this->medium($owner, $bytes);
            $media->usages()->create(['page_id' => $page->id, 'kind' => $kind, 'slot' => $kind.'-one']);
            $media->usages()->create(['page_id' => $other->id, 'kind' => $kind, 'slot' => $kind.'-two']);
            $this
                ->actingAs($owner)
                ->getJson('/api/v1/account/media?category='.$kind)
                ->assertOk()
                ->assertJsonCount(1, 'data.items')
                ->assertJsonPath('data.items.0.category', $kind);
        }
        $this
            ->getJson('/api/v1/account/media/summary')
            ->assertOk()
            ->assertJsonPath('data.quota.usage', 60)
            ->assertJsonPath('data.quota.limit', 5)
            ->assertJsonPath('data.quota.remaining', 0)
            ->assertJsonPath('data.categories.profile-image', 10)
            ->assertJsonPath('data.categories.link-thumbnail', 20)
            ->assertJsonPath('data.categories.og-image', 30)
            ->assertJsonPath('data.categories.multiple', 0);
        $superadmin = User::factory()->superadmin()->create();
        $this
            ->actingAs($superadmin)
            ->getJson('/api/v1/account/media/summary')
            ->assertOk()
            ->assertJsonPath('data.quota.mode', 'unlimited')
            ->assertJsonPath('data.quota.limit', null);
    }

    public function test_owner_without_pages_can_browse_paginated_account_library_and_foreign_media_is_hidden(): void
    {
        $owner = User::factory()->owner()->create();
        for ($i = 0; $i < 25; $i++) {
            $this->medium($owner);
        }
        $foreign = $this->medium(User::factory()->owner()->create());
        $this
            ->actingAs($owner)
            ->getJson('/api/v1/account/media')
            ->assertOk()
            ->assertJsonCount(24, 'data.items')
            ->assertJsonPath('data.pagination.total', 25)
            ->assertJsonPath('data.pagination.per_page', 24)
            ->assertJsonPath('data.items.0.can_delete', true);
        $this->getJson('/api/v1/account/media?page=2')->assertOk()->assertJsonCount(1, 'data.items');
        $this->getJson('/api/v1/account/media/'.$foreign->id)->assertNotFound();
        $this->getJson('/api/v1/account/media?category=invalid')->assertUnprocessable();
        $this->getJson('/api/v1/account/media?page=0')->assertUnprocessable();
    }

    public function test_two_owner_accounts_and_their_employees_keep_library_and_cleanup_access_separate(): void
    {
        Storage::fake('local');
        $accounts = [];
        for ($index = 0; $index < 2; $index++) {
            $owner = User::factory()->owner()->create();
            $employee = User::factory()->employee($owner)->create();
            $page = Page::factory()->create(['owner_user_id' => $owner->id]);
            PageAccess::query()->create(['page_id' => $page->id, 'user_id' => $employee->id, 'media' => 'write']);
            $medium = $this->medium($owner, 10);
            Storage::disk('local')->put($medium->path, 'private');
            $accounts[] = [$owner, $employee, $medium];
        }
        $base = '/api/v1/account/media';
        foreach ($accounts as $index => [$owner, $employee, $medium]) {
            $foreign = $accounts[1 - $index][2];
            foreach ([$owner, $employee] as $user) {
                $this
                    ->actingAs($user)
                    ->getJson($base)
                    ->assertOk()
                    ->assertJsonCount(1, 'data.items')
                    ->assertJsonPath('data.items.0.id', $medium->id)
                    ->assertJsonPath('data.items.0.can_delete', true);
                $this
                    ->getJson($base.'/summary')
                    ->assertOk()
                    ->assertJsonPath('data.quota.usage', 10);
                $this->getJson($base.'/'.$foreign->id)->assertNotFound();
                $this->getJson($base.'/'.$foreign->id.'/file')->assertNotFound();
                $this->postJson($base.'/deletion-preview', ['ids' => [$foreign->id]])->assertNotFound();
                $this
                    ->postJson($base.'/unused-preview')
                    ->assertOk()
                    ->assertJsonCount(1, 'data.items')
                    ->assertJsonPath('data.items.0.id', $medium->id);
            }
            $snapshot = $this
                ->actingAs($employee)
                ->postJson($base.'/unused-preview')
                ->assertOk()
                ->json('data');
            $this->deleteJson($base, ['ids' => [$medium->id], 'confirmation' => $snapshot['confirmation']])->assertOk();
            $this->getJson($base.'/'.$medium->id.'/file')->assertNotFound();
        }
    }

    public function test_gif_library_preview_preserves_mime_and_unpublished_usage_has_no_public_link(): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id, 'is_published' => false]);
        $image = imagecreatetruecolor(20, 20);
        ob_start();
        imagegif($image);
        $gif = ob_get_clean();
        imagedestroy($image);
        $pageBase = '/api/v1/pages/'.$page->slug;
        $key = $this
            ->actingAs($owner)
            ->postJson($pageBase.'/temporary-assets/background', ['file' => UploadedFile::fake()->createWithContent(
                'animation.gif',
                $gif,
            )])
            ->assertOk()
            ->json('data.key');
        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson($pageBase.'/content', [
                'revisions' => ['design' => 0],
                'design' => ['background_asset_key' => $key, 'theme_config' => ['background' => 'custom']],
            ])
            ->assertOk();
        $listing = $this
            ->getJson('/api/v1/account/media?category=background')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.mime_type', 'image/gif')
            ->assertJsonPath('data.items.0.usages.0.public_url', null);
        $this->get($listing->json('data.items.0.url'))->assertOk()->assertHeader('Content-Type', 'image/gif');
    }

    public function test_the_account_library_lists_and_serves_an_uploaded_svg(): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $this
            ->actingAs($owner)
            ->postJson('/api/v1/pages/'.$page->slug.'/images/background', ['revisions' => ['design' => $page->fresh()?->design_revision], 'file' => UploadedFile::fake()->createWithContent(
                'logo.svg',
                file_get_contents(base_path('tests/Fixtures/svg/script-onload.svg')),
            )])
            ->assertOk();
        $medium = Media::query()->firstOrFail();

        $listing = $this
            ->getJson('/api/v1/account/media?category=background')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.display_name', 'logo')
            ->assertJsonPath('data.items.0.mime_type', 'image/svg+xml')
            ->assertJsonPath('data.items.0.width', null)
            ->assertJsonPath('data.items.0.bytes', $medium->bytes);
        $file = $this
            ->get($listing->json('data.items.0.url'))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; img-src data:; style-src 'unsafe-inline'; sandbox");
        $this->assertStringNotContainsString('<script', $file->streamedContent());
        $this
            ->getJson('/api/v1/account/media/summary')
            ->assertOk()
            ->assertJsonPath('data.categories.background', $medium->bytes);
    }
}
