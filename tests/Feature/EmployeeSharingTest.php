<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Link;
use App\Models\Page;
use App\Models\User;
use App\Services\MediaCatalogService;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class EmployeeSharingTest extends TestCase
{
    use RefreshDatabase;

    private function grant(Page $page, string $media = 'read'): array
    {
        return [
            'page_id' => $page->id,
            'profile' => 'none',
            'design' => 'none',
            'links' => 'none',
            'support' => 'none',
            'analytics' => 'none',
            'media' => $media,
            'can_change_slug' => false,
        ];
    }

    public function test_owner_lists_only_own_employees_with_minimal_data_and_grants_media_independently(): void
    {
        $owner = User::factory()->owner()->create();
        $employee = User::factory()->employee($owner)->create();
        User::factory()->employee(User::factory()->owner()->create())->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        Sanctum::actingAs($owner);
        $this
            ->getJson('/api/v1/employees')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $employee->id)
            ->assertJsonMissingPath('data.0.authentication_methods')
            ->assertJsonMissingPath('data.0.global_legal_capabilities');
        $this
            ->putJson("/api/v1/employees/{$employee->id}/permissions", ['page_access' => [$this->grant($page)]])
            ->assertOk()
            ->assertJsonPath('data.page_access.0.media', 'read');
        Sanctum::actingAs($employee->fresh());
        $this
            ->getJson("/api/v1/pages/{$page->slug}")
            ->assertOk()
            ->assertJsonPath('data.permissions.media.read', true)
            ->assertJsonPath('data.permissions.media.write', false)
            ->assertJsonPath('data.permissions.profile.write', false);
        $this->putJson("/api/v1/pages/{$page->slug}", ['title' => 'forbidden'])->assertForbidden();
        $this->getJson('/api/v1/employees')->assertForbidden();
        $this->putJson("/api/v1/employees/{$employee->id}/permissions", ['page_access' => []])->assertForbidden();
    }

    public function test_page_grant_preserves_a_legal_permission_revoked_after_loading_the_employee(): void
    {
        $owner = User::factory()->owner()->create();
        $employee = User::factory()->employee($owner)->withGlobalPermissions(['legal_edit' => true])->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $revoked = false;
        Event::listen(TransactionBeginning::class, function () use ($employee, &$revoked): void {
            if ($revoked) {
                return;
            }

            $employee->globalPermissions()->update(['legal_edit' => false, 'legal_create' => false, 'legal_delete' => false]);
            $revoked = true;
        });

        Sanctum::actingAs($owner);
        $this->putJson("/api/v1/employees/{$employee->id}/permissions", ['page_access' => [$this->grant($page)]])
            ->assertOk();

        $this->assertTrue($revoked);
        $this->assertDatabaseHas('global_user_permissions', ['user_id' => $employee->id, 'legal_edit' => false]);
    }

    public function test_revocation_preserves_legal_rights_and_omitted_fields_preserve_media(): void
    {
        $admin = User::factory()->superadmin()->create();
        $owner = User::factory()->owner()->create();
        $employee = User::factory()->employee($owner)->withGlobalPermissions(['legal_edit' => true])->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $grant = $this->grant($page, 'write');
        Sanctum::actingAs($admin);
        $this
            ->putJson("/api/v1/accounts/{$employee->id}/permissions", [
                'account_version' => $employee->fresh()->authentication_version,
                'legal' => ['create' => false, 'edit' => true, 'delete' => false],
                'page_access' => [$grant],
            ])
            ->assertOk()
            ->assertJsonPath('data.page_access.0.media', 'write');
        unset($grant['media']);
        $this
            ->putJson("/api/v1/accounts/{$employee->id}/permissions", [
                'account_version' => $employee->fresh()->authentication_version,
                'legal' => ['create' => false, 'edit' => true, 'delete' => false],
                'page_access' => [$grant],
            ])
            ->assertOk()
            ->assertJsonPath('data.page_access.0.media', 'write');
        Sanctum::actingAs($owner);
        $token = $employee->createToken('open-draft')->plainTextToken;
        $this->putJson("/api/v1/employees/{$employee->id}/permissions", ['page_access' => []])->assertOk();
        $this->assertTrue($employee->fresh()?->globalPermissions?->legal_edit);
        $this->assertSame(0, $employee->pageAccesses()->count());
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson("/api/v1/pages/{$page->slug}")->assertForbidden();
    }

    public function test_combined_save_rolls_back_grants_and_status_when_activation_is_invalid(): void
    {
        $owner = User::factory()->owner()->create();
        $employee = User::factory()
            ->employee($owner)
            ->withGlobalPermissions(['legal_create' => false, 'legal_edit' => false, 'legal_delete' => false])->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        Sanctum::actingAs($owner);
        $url = "/api/v1/employees/{$employee->id}/permissions";
        $this->putJson($url, ['page_access' => [$this->grant($page)]])->assertOk();
        $before = $employee->fresh();
        $employee->createToken('preserved-token');
        $this
            ->putJson($url, ['page_access' => [], 'is_active' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('is_active');
        $this->assertSame($before?->is_active, $employee->fresh()?->is_active);
        $this->assertSame($before?->authentication_version, $employee->fresh()?->authentication_version);
        $this->assertSame(1, $employee->pageAccesses()->count());
        $this->assertSame(1, $employee->tokens()->count());
    }

    public function test_outdated_version_refuses_the_permission_save(): void
    {
        $owner = User::factory()->owner()->create();
        $employee = User::factory()->employee($owner)->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        Sanctum::actingAs($owner);
        $url = "/api/v1/employees/{$employee->id}/permissions";
        $version = $this->getJson('/api/v1/employees')->assertOk()->json('data.0.account_version');

        $this
            ->putJson($url, ['account_version' => $version, 'page_access' => [$this->grant($page, 'write')]])
            ->assertOk()
            ->assertJsonPath('data.account_version', $version + 1);
        $this->putJson($url, ['account_version' => $version, 'page_access' => []])->assertConflict();

        $this->assertSame('write', $employee->pageAccesses()->sole()->media->value);
    }

    public function test_owner_saves_grants_and_status_together(): void
    {
        $owner = User::factory()->owner()->create();
        $employee = User::factory()
            ->employee($owner)
            ->withGlobalPermissions(['legal_create' => false, 'legal_edit' => false, 'legal_delete' => false])->create(['is_active' => false]);
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        Sanctum::actingAs($owner);
        $url = "/api/v1/employees/{$employee->id}/permissions";
        $this
            ->putJson($url, ['page_access' => [$this->grant($page, 'write')], 'is_active' => true])
            ->assertOk()
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.page_access.0.media', 'write');
        $this
            ->putJson($url, ['page_access' => [], 'is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false)
            ->assertJsonCount(0, 'data.page_access');
        $this->assertSame(0, $employee->pageAccesses()->count());
    }

    public function test_foreign_employees_pages_and_global_legal_or_identity_changes_are_rejected(): void
    {
        $owner = User::factory()->owner()->create();
        $employee = User::factory()->employee($owner)->create();
        $foreign = User::factory()->employee(User::factory()->owner()->create())->create();
        $page = Page::factory()->create(['owner_user_id' => User::factory()->owner()->create()->id]);
        Sanctum::actingAs($owner);
        $this->putJson("/api/v1/employees/{$foreign->id}", ['is_active' => false])->assertForbidden();
        $this->deleteJson("/api/v1/employees/{$foreign->id}")->assertForbidden();
        $this->putJson("/api/v1/employees/{$employee->id}/permissions", ['page_access' => [$this->grant(
            $page,
        )]])->assertUnprocessable();
        $this->putJson("/api/v1/employees/{$employee->id}/permissions", [
            'page_access' => [],
            'legal' => ['edit' => true],
        ])->assertUnprocessable();
        $this->putJson("/api/v1/employees/{$employee->id}", [
            'is_active' => false,
            'email' => 'changed@example.com',
        ])->assertUnprocessable();
        $this->getJson('/api/v1/accounts')->assertForbidden();
    }

    public function test_deactivation_revokes_tokens_sessions_preserves_content_and_deletion_releases_quota(): void
    {
        $owner = User::factory()->owner()->create();
        $employee = User::factory()->employee($owner)->create();
        Storage::fake('local');
        Storage::disk('local')->put('backgrounds/shared.png', 'shared-media');
        app(MediaCatalogService::class)->register($owner->id, 'local', 'backgrounds/shared.png');
        $page = Page::factory()->create(['owner_user_id' => $owner->id, 'background_path' => 'backgrounds/shared.png']);
        $secondPage = Page::factory()->create([
            'owner_user_id' => $owner->id,
            'background_path' => 'backgrounds/shared.png',
        ]);
        $link = Link::factory()->create(['page_id' => $page->id]);
        Sanctum::actingAs($owner);
        $this->putJson("/api/v1/employees/{$employee->id}/permissions", ['page_access' => [$this->grant(
            $page,
            'write',
        )]])->assertOk();
        $token = $employee->createToken('draft')->plainTextToken;
        DB::table('sessions')->insert([
            'id' => 'employee-session',
            'user_id' => $employee->id,
            'payload' => '',
            'last_activity' => time(),
        ]);
        $this->putJson("/api/v1/employees/{$employee->id}", ['is_active' => false])->assertOk();
        $this->assertDatabaseMissing('sessions', ['id' => 'employee-session']);
        $this->assertSame(0, $employee->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->putJson("/api/v1/pages/{$page->slug}", [
            'title' => 'stale draft',
        ])->assertUnauthorized();
        $this->flushHeaders();
        Sanctum::actingAs($owner);
        $this->assertDatabaseHas('pages', ['id' => $page->id]);
        $this->getJson('/api/v1/account/quota')->assertJsonPath('data.quotas.employees.usage', 1);
        $this->putJson("/api/v1/employees/{$employee->id}", ['is_active' => true])->assertOk();
        $deletedToken = $employee->fresh()->createToken('deleted-draft')->plainTextToken;
        $this->deleteJson("/api/v1/employees/{$employee->id}")->assertOk();
        $this->assertDatabaseHas('pages', ['id' => $page->id]);
        $this->getJson('/api/v1/account/quota')->assertJsonPath('data.quotas.employees.usage', 0);
        $this->assertDatabaseMissing('users', ['id' => $employee->id]);
        $this->assertDatabaseHas('links', ['id' => $link->id]);
        $this->assertDatabaseHas('pages', ['id' => $secondPage->id, 'background_path' => 'backgrounds/shared.png']);
        Storage::disk('local')->assertExists('backgrounds/shared.png');
        $this->app['auth']->forgetGuards();
        $this->withToken($deletedToken)->putJson("/api/v1/pages/{$page->slug}", [
            'title' => 'deleted draft',
        ])->assertUnauthorized();
    }
}
