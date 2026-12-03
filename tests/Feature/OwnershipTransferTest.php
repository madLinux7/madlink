<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Invitation;
use App\Models\Legal;
use App\Models\Link;
use App\Models\Media;
use App\Models\Page;
use App\Models\PageAccess;
use App\Models\TemporaryAsset;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class OwnershipTransferTest extends TestCase
{
    use RefreshDatabase;

    public function test_page_transfer_moves_exclusive_media_without_copy_and_removes_all_grants(): void
    {
        $admin = User::factory()->superadmin()->create();
        $source = User::factory()->owner()->create();
        $target = User::factory()->owner()->create();
        $employee = User::factory()
            ->employee($source)
            ->withGlobalPermissions(['legal_create' => false, 'legal_edit' => false, 'legal_delete' => false])->create();
        $page = Page::factory()->create(['owner_user_id' => $source->id]);
        $media = $this->media($source);
        $page->update(['image_path' => $media->path]);
        PageAccess::create([
            'user_id' => $employee->id,
            'page_id' => $page->id,
            'profile' => 'write',
            'media' => 'write',
            'can_change_slug' => true,
        ]);
        Sanctum::actingAs($admin);
        $url = "/api/v1/page-assignments/{$page->id}";
        $preview = $this
            ->postJson($url.'/preview', ['owner_user_id' => $target->id])
            ->assertOk()
            ->assertJsonPath('data.allowed', true)
            ->json('data');
        $this->putJson($url, ['owner_user_id' => $target->id, 'confirmation' => $preview['confirmation']])->assertOk();
        $this->assertSame($target->id, $page->fresh()?->owner_user_id);
        $this->assertSame($target->id, $media->fresh()?->account_owner_id);
        $this->assertSame($source->id, $employee->fresh()?->account_owner_id);
        $this->assertSame(0, $page->accessGrants()->count());
        $this->assertSame([$media->path], Storage::disk('local')->allFiles());
        Sanctum::actingAs($source);
        $this->putJson("/api/v1/pages/{$page->slug}", ['title' => 'Old editor'])->assertForbidden();
        Sanctum::actingAs($employee);
        $this->putJson("/api/v1/pages/{$page->slug}", ['title' => 'Old editor'])->assertForbidden();
        Sanctum::actingAs($target);
        $this->putJson("/api/v1/pages/{$page->slug}", ['title' => 'New owner'])->assertOk();
    }

    public function test_shared_media_and_other_draft_reservations_block_with_faulty_pages_visible(): void
    {
        $admin = User::factory()->superadmin()->create();
        $source = User::factory()->owner()->create();
        $target = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $source->id]);
        $other = Page::factory()->unpublished()->create(['owner_user_id' => $source->id, 'theme' => 'missing']);
        $media = $this->media($source);
        $page->update(['image_path' => $media->path]);
        $other->update(['background_path' => $media->path]);
        Sanctum::actingAs($admin);
        $url = "/api/v1/page-assignments/{$page->id}";
        $preview = $this
            ->postJson($url.'/preview', ['owner_user_id' => $target->id])
            ->assertOk()
            ->assertJsonPath('data.allowed', false)
            ->json('data');
        $this->assertSame($other->id, $preview['media'][0]['blocking_pages'][0]['id']);
        $this->putJson($url, [
            'owner_user_id' => $target->id,
            'confirmation' => $preview['confirmation'],
        ])->assertUnprocessable();
        $other->update(['background_path' => null]);
        TemporaryAsset::create([
            'key' => (string) Str::ulid(),
            'page_id' => $other->id,
            'account_owner_id' => $source->id,
            'media_id' => $media->id,
            'kind' => 'background',
            'disk' => 'local',
            'path' => $media->path,
            'size' => 0,
            'reserved_bytes' => 0,
            'expires_at' => now()->addHour(),
        ]);
        $this
            ->postJson($url.'/preview', ['owner_user_id' => $target->id])
            ->assertOk()
            ->assertJsonPath('data.allowed', false)
            ->assertJsonPath('data.media.0.blocking_pages.0.id', $other->id);
        $this->assertSame($source->id, $page->fresh()?->owner_user_id);
    }

    public function test_quotas_and_stale_confirmation_reject_without_partial_changes(): void
    {
        $admin = User::factory()->superadmin()->create();
        $source = User::factory()->owner()->create();
        $target = User::factory()
            ->owner()
            ->create(['quota_overrides' => ['pages' => ['mode' => 'custom', 'value' => 0]]]);
        $page = Page::factory()->create(['owner_user_id' => $source->id]);
        Sanctum::actingAs($admin);
        $url = "/api/v1/page-assignments/{$page->id}";
        $preview = $this
            ->postJson($url.'/preview', ['owner_user_id' => $target->id])
            ->assertOk()
            ->assertJsonPath('data.allowed', false)
            ->json('data');
        $this->putJson($url, [
            'owner_user_id' => $target->id,
            'confirmation' => $preview['confirmation'],
        ])->assertUnprocessable();
        $target->forceFill(['quota_overrides' => []])->save();
        $this
            ->putJson($url, ['owner_user_id' => $target->id, 'confirmation' => $preview['confirmation']])
            ->assertConflict()
            ->assertExactJson([
                'data' => null,
                'message' => 'Transfer preview changed. Preview again.',
                'errors' => null,
            ]);
        $this->assertSame($source->id, $page->fresh()?->owner_user_id);
    }

    public function test_employee_move_checks_capacity_clears_grants_and_revokes_authentication(): void
    {
        $admin = User::factory()->superadmin()->create();
        $source = User::factory()->owner()->create();
        $target = User::factory()
            ->owner()
            ->create(['quota_overrides' => ['employees' => ['mode' => 'custom', 'value' => 0]]]);
        $employee = User::factory()
            ->employee($source)
            ->withGlobalPermissions(['legal_create' => false, 'legal_edit' => false, 'legal_delete' => false])->create();
        $page = Page::factory()->create(['owner_user_id' => $source->id]);
        PageAccess::create(['user_id' => $employee->id, 'page_id' => $page->id, 'profile' => 'write']);
        $employee->createToken('old');
        Sanctum::actingAs($admin);
        $url = "/api/v1/accounts/{$employee->id}/membership";
        $this->putJson($url, ['owner_user_id' => $target->id])->assertUnprocessable();
        $this->assertSame(1, $employee->pageAccesses()->count());
        $target->forceFill(['quota_overrides' => []])->save();
        $this->putJson($url, ['owner_user_id' => $target->id])->assertOk();
        $this->assertSame($target->id, $employee->fresh()?->account_owner_id);
        $this->assertSame(0, $employee->tokens()->count());
        $this->assertSame(0, $employee->pageAccesses()->count());
        $this->assertFalse($employee->fresh()?->is_active);
        $this->assertSame($source->id, $page->fresh()?->owner_user_id);
    }

    public function test_owner_deletion_reports_unused_media_and_open_assets_and_rechecks(): void
    {
        $admin = User::factory()->superadmin()->create();
        $owner = User::factory()->owner()->create();
        Sanctum::actingAs($admin);
        $media = $this->media($owner);
        $url = "/api/v1/accounts/{$owner->id}";
        $this
            ->getJson($url.'/deletion-preview')
            ->assertOk()
            ->assertJsonPath('data.allowed', false)
            ->assertJsonPath('data.blockers.media.0.id', $media->id);
        $this->deleteJson($url)->assertUnprocessable();
        $media->delete();
        $asset = TemporaryAsset::create([
            'key' => (string) Str::ulid(),
            'account_owner_id' => $owner->id,
            'kind' => 'background',
            'disk' => 'local',
            'path' => 'tmp/upload',
            'size' => 2,
            'reserved_bytes' => 2,
            'expires_at' => now()->addHour(),
        ]);
        $this->deleteJson($url)->assertUnprocessable();
        $asset->delete();
        $this->deleteJson($url)->assertOk();
    }

    public function test_only_superadmin_can_transfer_and_employees_cannot_be_owners(): void
    {
        $owner = User::factory()->owner()->create();
        $target = User::factory()->owner()->create();
        $employee = User::factory()->employee($owner)->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        Sanctum::actingAs($owner);
        $this->postJson("/api/v1/page-assignments/{$page->id}/preview", [
            'owner_user_id' => $target->id,
        ])->assertForbidden();
        $this->putJson("/api/v1/accounts/{$employee->id}/membership", [
            'owner_user_id' => $target->id,
        ])->assertForbidden();
        $this->getJson("/api/v1/accounts/{$target->id}/deletion-preview")->assertForbidden();
        Sanctum::actingAs(User::factory()->superadmin()->create());
        $this->postJson("/api/v1/page-assignments/{$page->id}/preview", [
            'owner_user_id' => $employee->id,
        ])->assertUnprocessable();
    }

    public function test_link_and_storage_limits_each_reject_a_populated_transfer_atomically(): void
    {
        $admin = User::factory()->superadmin()->create();
        foreach (['links', 'storage_bytes'] as $quota) {
            $source = User::factory()->owner()->create();
            $target = User::factory()
                ->owner()
                ->create(['quota_overrides' => [$quota => ['mode' => 'custom', 'value' => 0]]]);
            $page = Page::factory()->create(['owner_user_id' => $source->id]);
            $media = $this->media($source);
            $page->update(['image_path' => $media->path]);
            Link::factory()->create(['page_id' => $page->id, 'is_visible' => false]);
            $employee = User::factory()->employee($source)->create();
            PageAccess::create(['user_id' => $employee->id, 'page_id' => $page->id, 'media' => 'write']);
            Sanctum::actingAs($admin);
            $url = "/api/v1/page-assignments/{$page->id}";
            $preview = $this
                ->postJson($url.'/preview', ['owner_user_id' => $target->id])
                ->assertOk()
                ->assertJsonPath('data.allowed', false)
                ->json('data');
            $this->assertContains($quota, $preview['exceeded']);
            $this->putJson($url, [
                'owner_user_id' => $target->id,
                'confirmation' => $preview['confirmation'],
            ])->assertUnprocessable();
            $this->assertSame($source->id, $page->fresh()?->owner_user_id);
            $this->assertSame($source->id, $media->fresh()?->account_owner_id);
            $this->assertSame(1, $page->accessGrants()->count());
        }
    }

    public function test_live_drafts_move_once_and_new_owner_can_grant_their_employee_access(): void
    {
        $admin = User::factory()->superadmin()->create();
        $source = User::factory()->owner()->create();
        $target = User::factory()->owner()->create();
        $employee = User::factory()->employee($target)->create();
        $page = Page::factory()->unpublished()->create(['owner_user_id' => $source->id, 'theme' => 'missing-theme']);
        $media = $this->media($source);
        $page->update(['image_path' => $media->path]);
        $asset = TemporaryAsset::create([
            'key' => (string) Str::ulid(),
            'page_id' => $page->id,
            'account_owner_id' => $source->id,
            'kind' => 'background',
            'disk' => 'local',
            'path' => 'tmp/draft',
            'size' => 7,
            'reserved_bytes' => 7,
            'expires_at' => now()->addHour(),
        ]);
        Storage::disk('local')->put('tmp/draft', 'content');
        $legal = Legal::create(['name' => 'Global legal', 'type' => 'imprint']);
        $page->legals()->attach($legal);
        Sanctum::actingAs($admin);
        $url = "/api/v1/page-assignments/{$page->id}";
        $preview = $this
            ->postJson($url.'/preview', ['owner_user_id' => $target->id])
            ->assertOk()
            ->assertJsonPath('data.growth.storage_bytes', 12)
            ->json('data');
        $this->putJson($url, ['owner_user_id' => $target->id, 'confirmation' => $preview['confirmation']])->assertOk();
        $this->assertSame($target->id, $asset->fresh()->account_owner_id);
        $this->assertSame($page->id, $asset->fresh()->page_id);
        $this->assertSame(1, $page->legals()->count());
        $this->assertSame(1, Legal::count());
        Sanctum::actingAs($source);
        $this->getJson('/api/v1/account/quota')->assertJsonPath('data.quotas.storage_bytes.usage', 0);
        Sanctum::actingAs($target);
        $this->getJson('/api/v1/account/quota')->assertJsonPath('data.quotas.storage_bytes.usage', 12);
        $this->putJson("/api/v1/employees/{$employee->id}/permissions", [
            'page_access' => [[
                'page_id' => $page->id,
                'profile' => 'write',
                'design' => 'none',
                'links' => 'none',
                'support' => 'none',
                'analytics' => 'none',
                'media' => 'read',
                'can_change_slug' => false,
            ]],
        ])->assertOk();
        Sanctum::actingAs($employee->fresh());
        $this->putJson("/api/v1/pages/{$page->slug}", ['title' => 'New team'])->assertOk();
        $this->assertSame('content', Storage::disk('local')->get('tmp/draft'));
    }

    public function test_unrevoked_invitations_block_deletion_even_when_expired(): void
    {
        $admin = User::factory()->superadmin()->create();
        $owner = User::factory()->owner()->create();
        $invitation = Invitation::create([
            'email' => 'pending@example.com',
            'open_email' => 'pending@example.com',
            'role' => 'employee',
            'account_owner_id' => $owner->id,
            'invited_by' => $admin->id,
            'locale' => 'en',
            'page_access' => [],
            'token_hash' => hash('sha256', 'token'),
            'expires_at' => now()->subDay(),
        ]);
        Sanctum::actingAs($admin);
        $this
            ->getJson("/api/v1/accounts/{$owner->id}/deletion-preview")
            ->assertOk()
            ->assertJsonPath('data.blockers.invitations.0.id', $invitation->id);
        $this->deleteJson("/api/v1/accounts/{$owner->id}")->assertUnprocessable();
        $invitation->update(['revoked_at' => now(), 'open_email' => null]);
        $this->deleteJson("/api/v1/accounts/{$owner->id}")->assertOk();
        $this->assertNull($invitation->fresh()->account_owner_id);
    }

    public function test_a_page_cannot_be_transferred_to_its_current_owner(): void
    {
        $admin = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['owner_user_id' => $admin->id]);
        Sanctum::actingAs($admin);
        $url = "/api/v1/page-assignments/{$page->id}";
        $this
            ->postJson($url.'/preview', ['owner_user_id' => $admin->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('owner_user_id');
        $this
            ->putJson($url, ['owner_user_id' => $admin->id, 'confirmation' => str_repeat('a', 64)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('owner_user_id');
        $this->assertSame($admin->id, $page->fresh()?->owner_user_id);
        $this->assertSame(0, $page->fresh()?->profile_revision);
    }

    private function media(User $owner): Media
    {
        $path = 'uploads/'.Str::ulid().'.png';
        Storage::disk('local')->put($path, 'image');

        return Media::create([
            'account_owner_id' => $owner->id,
            'disk' => 'local',
            'path' => $path,
            'display_name' => 'Image',
            'mime_type' => 'image/png',
            'bytes' => 5,
            'width' => 300,
            'height' => 300,
        ]);
    }
}
