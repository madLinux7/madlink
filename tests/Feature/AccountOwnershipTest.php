<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Page;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class AccountOwnershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_without_pages_can_create_and_manage_their_own_page(): void
    {
        $admin = User::factory()->superadmin()->create();
        Sanctum::actingAs($admin);
        $ownerId = $this
            ->postJson('/api/v1/accounts', [
                'name' => 'Owner',
                'email' => 'owner@example.com',
                'password' => 'password',
                'password_confirmation' => 'password',
                'role' => 'owner',
            ])
            ->assertCreated()
            ->assertJsonPath('data.role', 'owner')
            ->assertJsonPath('data.is_active', true)
            ->json('data.id');

        Sanctum::actingAs(User::findOrFail($ownerId));
        $this
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.navigation.pages', true)
            ->assertJsonPath('data.permissions.create_page', true);
        $this->getJson('/api/v1/pages')->assertOk()->assertJsonCount(0, 'data');
        $this
            ->postJson('/api/v1/pages', ['slug' => 'owners-page'])
            ->assertCreated()
            ->assertJsonPath('data.owner_user_id', $ownerId)
            ->assertJsonPath('data.permissions.profile.write', true);
        $this->putJson('/api/v1/pages/owners-page', ['title' => 'Owner title'])->assertOk();
        $this->deleteJson('/api/v1/pages/owners-page')->assertOk();
        $this->getJson('/api/v1/pages')->assertJsonCount(0, 'data');
    }

    public function test_membership_ownership_and_grants_cannot_be_changed_or_cross_accounts(): void
    {
        $admin = User::factory()->superadmin()->create();
        $owner = User::factory()->owner()->create();
        $other = User::factory()->owner()->create();
        $employee = User::factory()->employee($owner)->create();
        $page = Page::factory()->create(['owner_user_id' => $other->id]);
        Sanctum::actingAs($admin);
        $this->putJson("/api/v1/accounts/{$employee->id}", [
            'account_owner_id' => $other->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('account_owner_id');
        $this->putJson("/api/v1/accounts/{$employee->id}", [
            'role' => 'owner',
        ])->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->putJson("/api/v1/pages/{$page->slug}", [
            'owner_user_id' => $owner->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('owner_user_id');
        $access = [
            'profile' => 'write',
            'design' => 'none',
            'links' => 'none',
            'support' => 'none',
            'analytics' => 'none',
            'can_change_slug' => false,
        ];
        $this->putJson("/api/v1/accounts/{$employee->id}/pages/{$page->id}/access", $access)
            ->assertUnprocessable();
        $this->putJson("/api/v1/accounts/{$employee->id}/permissions", [
            'account_version' => $employee->fresh()->authentication_version,
            'legal' => ['create' => false, 'edit' => true, 'delete' => false],
            'page_access' => [['page_id' => $page->id, ...$access]],
        ])->assertUnprocessable();
        $this->postJson('/api/v1/accounts', [
            'name' => 'Employee',
            'email' => 'bad-employee@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'role' => 'employee',
            'account_owner_id' => $owner->id,
            'page_access' => [['page_id' => $page->id, ...$access]],
        ])->assertUnprocessable();
    }

    public function test_owner_deletion_is_blocked_by_pages_including_faulty_drafts_and_employees(): void
    {
        $admin = User::factory()->superadmin()->create();
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->unpublished()->create(['owner_user_id' => $owner->id, 'theme' => 'missing-theme']);
        Sanctum::actingAs($admin);
        $this->deleteJson("/api/v1/accounts/{$owner->id}")->assertUnprocessable();
        $page->delete();
        $employee = User::factory()->employee($owner)->disabled()->create();
        $this->deleteJson("/api/v1/accounts/{$owner->id}")->assertUnprocessable();
        $this->deleteJson("/api/v1/accounts/{$employee->id}")->assertOk();
        $this->deleteJson("/api/v1/accounts/{$owner->id}")->assertOk();
    }

    public function test_refused_deletion_names_what_blocks_it(): void
    {
        $owner = User::factory()->owner()->create();
        Page::factory()->count(2)->sequence(['slug' => 'first'], ['slug' => 'second'])->create(['owner_user_id' => $owner->id]);
        Sanctum::actingAs(User::factory()->superadmin()->create());
        $refusal = fn (): string => $this
            ->deleteJson("/api/v1/accounts/{$owner->id}")
            ->assertUnprocessable()
            ->json('errors.account.1');

        $this->assertMatchesRegularExpression('/^pages: 2 \((first, second|second, first)\)$/', $refusal());

        Page::factory()->count(20)->create(['owner_user_id' => $owner->id]);
        $this->assertStringStartsWith('pages: 22 (', $refusal());
        $this->assertSame(19, substr_count($refusal(), ', '));
        $this->assertSame(22, Page::query()->where('owner_user_id', $owner->id)->count());
        $this->assertModelExists($owner);
    }

    public function test_owners_and_employees_only_access_pages_of_their_account_and_admin_retains_global_access(): void
    {
        $admin = User::factory()->superadmin()->create();
        $owner = User::factory()
            ->owner()
            ->withGlobalPermissions(['legal_create' => false, 'legal_edit' => false, 'legal_delete' => false])->create();
        $other = User::factory()->owner()->create();
        $employee = User::factory()->employee($owner)->create();
        $own = Page::factory()->create(['owner_user_id' => $owner->id, 'theme' => 'missing-theme']);
        $foreign = Page::factory()->create(['owner_user_id' => $other->id]);
        $access = [
            'profile' => 'read',
            'design' => 'write',
            'links' => 'none',
            'support' => 'none',
            'analytics' => 'none',
            'can_change_slug' => true,
        ];
        Sanctum::actingAs($owner);
        $this->getJson('/api/v1/pages')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $own->id);
        $this->getJson("/api/v1/pages/{$own->slug}")->assertOk()->assertJsonPath('data.permissions.delete', true);
        $this->putJson("/api/v1/pages/{$own->slug}", ['theme' => 'aviditas'])->assertOk();
        $this->getJson("/api/v1/pages/{$foreign->slug}")->assertForbidden();
        $this->putJson("/api/v1/pages/{$foreign->slug}", ['title' => 'Blocked'])->assertForbidden();
        $this->deleteJson("/api/v1/pages/{$foreign->slug}")->assertForbidden();
        $this->getJson('/api/v1/me')->assertJsonPath('data.global_legal_capabilities.edit', false);
        Sanctum::actingAs($admin);
        $this->putJson("/api/v1/accounts/{$employee->id}/pages/{$own->id}/access", $access)->assertOk();
        // A stale or externally inserted cross-account grant must never authorize access.
        DB::table('page_user_permissions')->insert([
            'id' => (string) Str::ulid(),
            'user_id' => $employee->id,
            'page_id' => $foreign->id,
            ...$access,
        ]);
        Sanctum::actingAs($employee->fresh());
        $this->getJson('/api/v1/pages')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $own->id);
        $this->getJson("/api/v1/pages/{$own->slug}")->assertOk()->assertJsonPath('data.permissions.delete', false);
        $this->putJson("/api/v1/pages/{$own->slug}", ['title' => 'Blocked'])->assertForbidden();
        $this->putJson("/api/v1/pages/{$own->slug}", ['slug' => 'employee-slug'])->assertOk();
        $this->putJson('/api/v1/pages/employee-slug', ['theme' => 'humilis'])->assertOk();
        $this->postJson('/api/v1/pages', ['slug' => 'blocked'])->assertForbidden();
        $this->deleteJson('/api/v1/pages/employee-slug')->assertForbidden();
        $this->getJson("/api/v1/pages/{$foreign->slug}")->assertForbidden();
        $this->putJson("/api/v1/pages/{$foreign->slug}", ['slug' => 'foreign-slug'])->assertForbidden();
        $this->getJson("/api/v1/pages/{$foreign->slug}/legal")->assertForbidden();
        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/pages')->assertJsonCount(2, 'data');
        $this->putJson("/api/v1/pages/{$foreign->slug}", ['title' => 'Admin change'])->assertOk();
        $this
            ->postJson('/api/v1/pages', ['slug' => 'admin-page'])
            ->assertCreated()
            ->assertJsonPath('data.owner_user_id', $admin->id);
    }

    public function test_account_creation_requires_an_explicit_role_and_valid_owner_for_employees(): void
    {
        $admin = User::factory()->superadmin()->create();
        $owner = User::factory()->owner()->create();
        $employee = User::factory()->employee($owner)->create();
        Sanctum::actingAs($admin);
        $data = [
            'name' => 'Created',
            'email' => 'created@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ];
        $this->postJson('/api/v1/accounts', $data)->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->postJson('/api/v1/accounts', [...$data, 'role' => 'superadmin'])->assertUnprocessable();
        $this->postJson('/api/v1/accounts', [...$data, 'role' => 'employee'])->assertUnprocessable();
        $this->postJson('/api/v1/accounts', [
            ...$data,
            'role' => 'employee',
            'account_owner_id' => $employee->id,
        ])->assertUnprocessable();
        $this->postJson('/api/v1/accounts', [
            ...$data,
            'role' => 'employee',
            'account_owner_id' => [$owner->id],
        ])->assertUnprocessable();
        $this->postJson('/api/v1/accounts', [
            ...$data,
            'role' => 'owner',
            'account_owner_id' => $owner->id,
        ])->assertUnprocessable();
        $this->postJson('/api/v1/pages', ['slug' => 'forged', 'owner_user_id' => $employee->id])->assertUnprocessable();
        $this
            ->postJson('/api/v1/accounts', [...$data, 'role' => 'employee', 'account_owner_id' => $owner->id])
            ->assertCreated()
            ->assertJsonPath('data.account_owner_id', $owner->id)
            ->assertJsonPath('data.is_active', false);
    }
}
