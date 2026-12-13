<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Enums\AccountRole;
use App\Models\Page;
use App\Models\PageAccess;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use LogicException;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class AccountAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_permissions_save_acquires_sqlite_write_lock_before_reading(): void
    {
        $database = tempnam(sys_get_temp_dir(), 'madlink-account-permissions-');
        $this->assertIsString($database);
        $originalConnection = DB::getDefaultConnection();
        $connection = array_replace(config('database.connections.sqlite'), [
            'url' => null, 'database' => $database, 'journal_mode' => 'WAL', 'busy_timeout' => 0,
        ]);
        config(['database.connections.permissions_save' => $connection, 'database.connections.competing_save' => $connection]);
        DB::setDefaultConnection('permissions_save');

        try {
            $this->artisan('migrate', ['--force' => true, '--no-interaction' => true])->assertSuccessful();
            $superadmin = User::factory()->superadmin()->create();
            [$first, $second] = User::factory()->owner()->count(2)->create()->all();
            Sanctum::actingAs($superadmin);
            $competitor = DB::connection('competing_save');
            $competitor->getPdo();
            $competingWrite = null;

            DB::listen(function (QueryExecuted $query) use ($competitor, $second, &$competingWrite): void {
                if ($competingWrite !== null || $query->connectionName !== 'permissions_save'
                    || $query->connection->transactionLevel() === 0 || ! str_starts_with($query->sql, 'select ')) {
                    return;
                }

                // A commit after the first read invalidates a deferred SQLite write.
                try {
                    $competitor->table('users')->where('id', $second->id)->update(['name' => 'Competing edit']);
                    $competingWrite = 'written';
                } catch (QueryException $exception) {
                    $competingWrite = $exception->errorInfo[1];
                }
            });

            foreach ([$first, $second] as $account) {
                $this->putJson("/api/v1/accounts/{$account->id}/permissions", [
                    'account_version' => $account->authentication_version,
                    'legal' => ['create' => false, 'edit' => false, 'delete' => false],
                    'infrastructure' => ['edit' => true],
                    'page_access' => [],
                ])->assertOk()->assertJsonPath('data.global_infrastructure_capabilities.edit', true);
            }

            $this->assertSame(5, $competingWrite);
        } finally {
            DB::setDefaultConnection($originalConnection);
            DB::purge('competing_save');
            DB::purge('permissions_save');
            unlink($database);
        }
    }

    public function test_stale_account_permissions_cannot_restore_a_revoked_theme_right(): void
    {
        $superadmin = User::factory()->superadmin()->create();
        $owner = User::factory()->owner()->withGlobalPermissions(['theme_install' => true])->create();
        Sanctum::actingAs($superadmin);

        $url = "/api/v1/accounts/{$owner->id}";
        $account = collect($this->getJson('/api/v1/accounts')->assertOk()->json('data'))
            ->firstWhere('id', $owner->id);
        $payload = [
            'legal' => ['create' => false, 'edit' => false, 'delete' => false],
            'page_access' => [],
        ];
        $this->putJson("$url/permissions", $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('account_version');
        $payload['account_version'] = $account['account_version'];

        $this->putJson("$url/permissions", [...$payload, 'themes' => ['install' => false]])
            ->assertOk()->assertJsonPath('data.account_version', $account['account_version'] + 1);

        $this->putJson("$url/permissions", [
            ...$payload,
            'themes' => ['install' => true],
            'infrastructure' => ['edit' => true],
        ])->assertConflict();

        $current = $this->getJson($url)->assertOk()
            ->assertJsonPath('data.global_theme_capabilities.install', false)
            ->assertJsonPath('data.global_infrastructure_capabilities.edit', false)
            ->json('data');

        $this->putJson("$url/permissions", [
            ...$payload,
            'account_version' => $current['account_version'],
            'infrastructure' => ['edit' => true],
        ])->assertOk()
            ->assertJsonPath('data.global_theme_capabilities.install', false)
            ->assertJsonPath('data.global_infrastructure_capabilities.edit', true);
    }

    public function test_infrastructure_rights_are_independent_and_preserved_when_omitted(): void
    {
        $superadmin = User::factory()->superadmin()->create();
        $owner = User::factory()->owner()->create();
        Sanctum::actingAs($superadmin);
        $payload = ['legal' => ['create' => false, 'edit' => false, 'delete' => false], 'page_access' => []];

        foreach ([false, true] as $edit) {
            $rights = ['edit' => $edit];
            $this->putJson("/api/v1/accounts/{$owner->id}/permissions", [...$payload, 'account_version' => $owner->fresh()->authentication_version, 'infrastructure' => $rights])
                ->assertOk()->assertJsonPath('data.global_infrastructure_capabilities', $rights);
            $this->assertSame($rights, $owner->fresh()->effectiveGlobalInfrastructureCapabilities());
            $this->putJson("/api/v1/accounts/{$owner->id}/permissions", [...$payload, 'account_version' => $owner->fresh()->authentication_version])
                ->assertOk()->assertJsonPath('data.global_infrastructure_capabilities', $rights);
        }
    }

    public function test_unknown_infrastructure_capabilities_are_rejected(): void
    {
        $superadmin = User::factory()->superadmin()->create();
        $owner = User::factory()->owner()->create();
        Sanctum::actingAs($superadmin);
        $this->putJson("/api/v1/accounts/{$owner->id}/permissions", [
            'account_version' => $owner->fresh()->authentication_version,
            'legal' => ['create' => false, 'edit' => false, 'delete' => false],
            'page_access' => [],
            'infrastructure' => ['edit' => true, 'unknown' => true],
        ])->assertUnprocessable()->assertJsonValidationErrors('infrastructure');
    }

    public function test_employee_remains_active_with_only_infrastructure_right_and_loses_access_on_revocation(): void
    {
        $superadmin = User::factory()->superadmin()->create();
        $owner = User::factory()->owner()->create();
        $employee = User::factory()->employee($owner)->withGlobalPermissions(['infrastructure_edit' => true])->create();
        $this->assertTrue($employee->hasAnyEffectiveCapability());
        Sanctum::actingAs($superadmin);
        $payload = ['legal' => ['create' => false, 'edit' => false, 'delete' => false], 'page_access' => []];
        $this->putJson("/api/v1/accounts/{$employee->id}/permissions", [...$payload, 'account_version' => $employee->fresh()->authentication_version])->assertOk();
        $this->assertTrue($employee->fresh()->is_active);
        $version = $employee->fresh()->authentication_version;
        $this->putJson("/api/v1/accounts/{$employee->id}/permissions", [...$payload, 'account_version' => $employee->fresh()->authentication_version, 'infrastructure' => ['edit' => false]])->assertOk();
        $this->assertFalse($employee->fresh()->is_active);
        $this->assertGreaterThan($version, $employee->fresh()->authentication_version);
    }

    public function test_global_theme_rights_are_independent_preserved_when_omitted_and_revocable(): void
    {
        $superadmin = User::factory()->superadmin()->create();
        $owner = User::factory()->owner()->create();
        $owner->globalPermissions()->delete();
        Sanctum::actingAs($superadmin);
        $payload = ['legal' => ['create' => false, 'edit' => false, 'delete' => false], 'page_access' => []];

        $this
            ->putJson("/api/v1/accounts/{$owner->id}/permissions", [...$payload, 'account_version' => $owner->fresh()->authentication_version, 'themes' => ['install' => true]])
            ->assertOk()
            ->assertJsonPath('data.global_theme_capabilities', ['install' => true, 'uninstall' => false]);
        $version = $owner->fresh()?->authentication_version;
        $this
            ->putJson("/api/v1/accounts/{$owner->id}/permissions", [...$payload, 'account_version' => $owner->fresh()->authentication_version])
            ->assertOk()
            ->assertJsonPath('data.global_theme_capabilities', ['install' => true, 'uninstall' => false]);
        $this
            ->putJson("/api/v1/accounts/{$owner->id}/permissions", [...$payload, 'account_version' => $owner->fresh()->authentication_version, 'themes' => ['uninstall' => true]])
            ->assertOk()
            ->assertJsonPath('data.global_theme_capabilities', ['install' => true, 'uninstall' => true]);
        $this
            ->putJson("/api/v1/accounts/{$owner->id}/permissions", [...$payload, 'account_version' => $owner->fresh()->authentication_version, 'themes' => ['install' => false]])
            ->assertOk()
            ->assertJsonPath('data.global_theme_capabilities', ['install' => false, 'uninstall' => true]);
        $this
            ->putJson("/api/v1/accounts/{$owner->id}/permissions", [...$payload, 'account_version' => $owner->fresh()->authentication_version, 'themes' => ['uninstall' => false]])
            ->assertOk()
            ->assertJsonPath('data.global_theme_capabilities', ['install' => false, 'uninstall' => false]);
        $this->assertGreaterThan($version, $owner->fresh()?->authentication_version);
        $this->assertDatabaseHas('security_audits', [
            'event' => 'account.permissions_updated',
            'actor_user_id' => $superadmin->id,
        ]);
    }

    public function test_global_theme_rights_never_derive_from_employee_flags_or_page_access(): void
    {
        $superadmin = User::factory()->superadmin()->create();
        $owner = User::factory()->owner()->create();
        $employee = User::factory()->employee($owner)->withGlobalPermissions(['theme_install' => true, 'theme_uninstall' => true])->create();
        $this->assertTrue($superadmin->canInstallThemes());
        $this->assertTrue($superadmin->canUninstallThemes());
        $this->assertFalse($owner->canInstallThemes());
        $this->assertFalse($owner->canUninstallThemes());
        $this->assertFalse($employee->canInstallThemes());
        $this->assertFalse($employee->canUninstallThemes());

        Sanctum::actingAs($employee);
        $this
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.global_theme_capabilities', ['install' => false, 'uninstall' => false]);

        Sanctum::actingAs($superadmin);
        $this
            ->putJson("/api/v1/accounts/{$employee->id}/permissions", [
                'account_version' => $employee->fresh()->authentication_version,
                'legal' => ['create' => false, 'edit' => false, 'delete' => false],
                'page_access' => [],
                'themes' => ['install' => true],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('themes');
    }

    public function test_infrastructure_permissions_cannot_be_self_assigned_or_set_through_other_account_endpoints(): void
    {
        $superadmin = User::factory()->superadmin()->create();
        $owner = User::factory()->owner()->create();
        $employee = User::factory()->employee($owner)->create();
        Sanctum::actingAs($owner);
        $this
            ->putJson('/api/v1/security/identity', [
                'name' => $owner->name,
                'email' => $owner->email,
                'infrastructure' => ['edit' => true],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('infrastructure');
        $this->putJson("/api/v1/accounts/{$owner->id}/permissions", [
            'account_version' => $owner->fresh()->authentication_version,
            'legal' => ['create' => false, 'edit' => false, 'delete' => false],
            'page_access' => [],
            'infrastructure' => ['create' => true, 'delete' => true],
        ])->assertForbidden();
        $this
            ->putJson("/api/v1/employees/{$employee->id}/permissions", [
                'page_access' => [],
                'infrastructure' => ['edit' => true],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('infrastructure');
        $this->putJson("/api/v1/employees/{$employee->id}", [
            'is_active' => true,
            'infrastructure_unknown' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('infrastructure_unknown');

        Sanctum::actingAs($superadmin);
        $this
            ->putJson("/api/v1/accounts/{$owner->id}", ['infrastructure_unknown' => true, 'infrastructure' => ['edit' => true]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['infrastructure_unknown', 'infrastructure']);
        $this
            ->postJson('/api/v1/accounts', [
                'name' => 'Owner',
                'email' => 'infrastructure-owner@example.com',
                'password' => 'password',
                'password_confirmation' => 'password',
                'role' => 'owner',
                'infrastructure_unknown' => true,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('infrastructure_unknown');
        $this->assertFalse($owner->fresh()->effectiveGlobalInfrastructureCapabilities()['edit']);
    }

    public function test_theme_permissions_cannot_be_self_assigned_or_set_through_other_account_endpoints(): void
    {
        $superadmin = User::factory()->superadmin()->create();
        $owner = User::factory()->owner()->create();
        $employee = User::factory()->employee($owner)->create();
        Sanctum::actingAs($owner);
        $this
            ->putJson('/api/v1/security/identity', [
                'name' => $owner->name,
                'email' => $owner->email,
                'themes' => ['install' => true],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('themes');
        $this->putJson("/api/v1/accounts/{$owner->id}/permissions", [
            'account_version' => $owner->fresh()->authentication_version,
            'legal' => ['create' => false, 'edit' => false, 'delete' => false],
            'page_access' => [],
            'themes' => ['install' => true, 'uninstall' => true],
        ])->assertForbidden();
        $this
            ->putJson("/api/v1/employees/{$employee->id}/permissions", [
                'page_access' => [],
                'themes' => ['install' => true],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('themes');
        $this->putJson("/api/v1/employees/{$employee->id}", [
            'is_active' => true,
            'theme_install' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('theme_install');

        Sanctum::actingAs($superadmin);
        $this
            ->putJson("/api/v1/accounts/{$owner->id}", ['theme_install' => true, 'themes' => ['install' => true]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['theme_install', 'themes']);
        $this
            ->postJson('/api/v1/accounts', [
                'name' => 'Owner',
                'email' => 'theme-owner@example.com',
                'password' => 'password',
                'password_confirmation' => 'password',
                'role' => 'owner',
                'theme_install' => true,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('theme_install');
        $this->assertFalse($owner->fresh()->canInstallThemes());
    }

    public function test_database_and_model_enforce_the_permanent_single_superadmin_invariant(): void
    {
        $superadmin = User::factory()->superadmin()->create();

        try {
            User::factory()->superadmin()->create();
            $this->fail('The partial unique index allowed a second superadmin.');
        } catch (QueryException) {
            $this->assertDatabaseCount('users', 1);
        }

        $this->expectException(LogicException::class);
        $superadmin->update(['role' => AccountRole::Employee]);
    }

    public function test_superadmin_cannot_be_disabled_or_deleted(): void
    {
        $superadmin = User::factory()->superadmin()->create();

        try {
            $superadmin->update(['is_active' => false]);
            $this->fail('The superadmin was disabled.');
        } catch (LogicException) {
            $this->assertTrue($superadmin->fresh()?->is_active);
        }

        $this->expectException(LogicException::class);
        $superadmin->delete();
    }

    public function test_pages_and_legal_configs_are_installation_owned(): void
    {
        $this->assertFalse(Schema::hasColumn('pages', 'user_id'));
        $this->assertFalse(Schema::hasColumn('legals', 'user_id'));
    }

    public function test_restricted_page_permissions_are_independent_and_superadmin_is_universal(): void
    {
        $page = Page::factory()->create();
        $restricted = User::factory()->withGlobalPermissions([
            'legal_create' => false,
            'legal_edit' => false,
            'legal_delete' => false,
        ])->create();
        $superadmin = User::factory()->superadmin()->create();

        PageAccess::create([
            'user_id' => $restricted->id,
            'page_id' => $page->id,
            'profile' => 'read',
            'design' => 'none',
            'links' => 'write',
            'support' => 'none',
            'analytics' => 'read',
            'can_change_slug' => false,
        ]);

        $this->assertTrue(Gate::forUser($restricted)->allows('view', $page));
        $this->assertTrue(Gate::forUser($restricted)->allows('readProfile', $page));
        $this->assertFalse(Gate::forUser($restricted)->allows('writeProfile', $page));
        $this->assertTrue(Gate::forUser($restricted)->allows('writeLinks', $page));
        $this->assertFalse(Gate::forUser($restricted)->allows('changeSlug', $page));
        $this->assertFalse(Gate::forUser($restricted)->allows('assignLegal', $page));
        $this->assertFalse(Gate::forUser($restricted)->allows('delete', $page));

        $this->assertTrue(Gate::forUser($superadmin)->allows('writeProfile', $page));
        $this->assertTrue(Gate::forUser($superadmin)->allows('delete', $page));
    }

    public function test_new_restricted_accounts_derive_their_active_status_from_granted_capabilities(): void
    {
        $superadmin = User::factory()->superadmin()->create(['password' => 'password']);
        Sanctum::actingAs($superadmin);

        $this->postJson('/api/v1/accounts', [
            'name' => 'Empty account',
            'email' => 'empty@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'role' => 'employee',
            'account_owner_id' => $superadmin->id,
            'is_active' => true,
        ])->assertCreated();

        $this->assertDatabaseHas('users', [
            'email' => 'empty@example.com',
            'is_active' => false,
            'role' => AccountRole::Employee->value,
        ]);

        $this
            ->postJson('/api/v1/accounts', [
                'name' => 'Legal account',
                'email' => 'legal@example.com',
                'password' => 'password',
                'password_confirmation' => 'password',
                'role' => 'employee',
                'account_owner_id' => $superadmin->id,
                'is_active' => false,
                'legal_edit' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.global_legal_capabilities.edit', true);

        $legalAccount = User::query()->where('email', 'legal@example.com')->sole();
        $this->assertDatabaseHas('global_user_permissions', [
            'user_id' => $legalAccount->id,
            'legal_create' => false,
            'legal_edit' => true,
            'legal_delete' => false,
        ]);

        $page = Page::factory()->create();

        $this
            ->postJson('/api/v1/accounts', [
                'name' => 'Page access account',
                'email' => 'page-access@example.com',
                'password' => 'password',
                'password_confirmation' => 'password',
                'role' => 'employee',
                'account_owner_id' => $superadmin->id,
                'page_access' => [[
                    'page_id' => $page->id,
                    'profile' => 'read',
                    'design' => 'none',
                    'links' => 'none',
                    'support' => 'none',
                    'analytics' => 'none',
                    'can_change_slug' => false,
                ]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.is_active', true);
    }

    public function test_permissions_update_transfers_capabilities_between_global_and_page_grants_atomically(): void
    {
        $superadmin = User::factory()->superadmin()->create();
        $account = User::factory()->withGlobalPermissions(['legal_create' => true])->create(['is_active' => true]);
        $page = Page::factory()->create();
        Sanctum::actingAs($superadmin);

        $pageAccess = [
            'page_id' => $page->id,
            'profile' => 'read',
            'design' => 'none',
            'links' => 'none',
            'support' => 'none',
            'analytics' => 'none',
            'can_change_slug' => false,
        ];

        $this
            ->putJson("/api/v1/accounts/{$account->id}/permissions", [
                'account_version' => $account->fresh()->authentication_version,
                'legal' => ['create' => false, 'edit' => false, 'delete' => false],
                'page_access' => [$pageAccess],
            ])
            ->assertOk()
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.page_access.0.page_id', $page->id);

        $this
            ->putJson("/api/v1/accounts/{$account->id}/permissions", [
                'account_version' => $account->fresh()->authentication_version,
                'legal' => ['create' => false, 'edit' => true, 'delete' => false],
                'page_access' => [[
                    ...$pageAccess,
                    'profile' => 'none',
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.global_legal_capabilities.edit', true)
            ->assertJsonCount(0, 'data.page_access');

        $this
            ->putJson("/api/v1/accounts/{$account->id}/permissions", [
                'account_version' => $account->fresh()->authentication_version,
                'legal' => ['create' => false, 'edit' => false, 'delete' => false],
                'page_access' => [],
            ])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseMissing('page_user_permissions', [
            'user_id' => $account->id,
            'page_id' => $page->id,
        ]);
    }

    public function test_restricted_accounts_can_be_manually_disabled_but_losing_all_permissions_always_disables_them(): void
    {
        $superadmin = User::factory()->superadmin()->create();
        $account = User::factory()->withGlobalPermissions(['legal_edit' => true])->create(['is_active' => true]);
        Sanctum::actingAs($superadmin);

        $this->putJson("/api/v1/accounts/{$account->id}", [
            'is_active' => false,
        ])->assertOk()->assertJsonPath('data.is_active', false);

        $this->putJson("/api/v1/accounts/{$account->id}", [
            'is_active' => true,
        ])->assertOk()->assertJsonPath('data.is_active', true);

        $this
            ->putJson("/api/v1/accounts/{$account->id}/permissions", [
                'account_version' => $account->fresh()->authentication_version,
                'legal' => ['create' => false, 'edit' => false, 'delete' => false],
                'page_access' => [],
            ])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);
    }

    public function test_revoking_the_last_page_permission_disables_an_enabled_restricted_account(): void
    {
        $superadmin = User::factory()->superadmin()->create();
        $page = Page::factory()->create();
        $account = User::factory()->withGlobalPermissions([
            'legal_create' => false,
            'legal_edit' => false,
            'legal_delete' => false,
        ])->create(['is_active' => true]);
        PageAccess::create([
            'user_id' => $account->id,
            'page_id' => $page->id,
            'profile' => 'read',
            'design' => 'none',
            'links' => 'none',
            'support' => 'none',
            'analytics' => 'none',
            'can_change_slug' => false,
        ]);
        Sanctum::actingAs($superadmin);

        $this->putJson("/api/v1/accounts/{$account->id}/pages/{$page->id}/access", [
            'profile' => 'none',
            'design' => 'none',
            'links' => 'none',
            'support' => 'none',
            'analytics' => 'none',
            'can_change_slug' => false,
        ])->assertOk()->assertJsonPath('data', null);

        $this->assertFalse($account->fresh()?->is_active);
    }

    public function test_legal_permission_hierarchy_is_enforced_for_account_creation_and_updates(): void
    {
        $superadmin = User::factory()->superadmin()->create();
        Sanctum::actingAs($superadmin);

        $created = $this
            ->postJson('/api/v1/accounts', [
                'name' => 'Legal creator',
                'email' => 'legal-creator@example.com',
                'password' => 'password',
                'password_confirmation' => 'password',
                'role' => 'employee',
                'account_owner_id' => $superadmin->id,
                'legal_create' => true,
                'legal_edit' => false,
                'legal_delete' => false,
            ])
            ->assertCreated()
            ->assertJsonPath('data.global_legal_capabilities.create', true)
            ->assertJsonPath('data.global_legal_capabilities.edit', true)
            ->json('data');

        $this
            ->putJson("/api/v1/accounts/{$created['id']}/permissions", [
                'account_version' => $created['account_version'],
                'legal' => ['create' => false, 'edit' => false, 'delete' => true],
                'page_access' => [],
            ])
            ->assertOk()
            ->assertJsonPath('data.global_legal_capabilities.create', true)
            ->assertJsonPath('data.global_legal_capabilities.edit', true)
            ->assertJsonPath('data.global_legal_capabilities.delete', true);
    }

    public function test_restricted_accounts_cannot_use_account_management_api(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/accounts')->assertForbidden();
    }

    public function test_page_access_updates_use_a_shaped_resource_and_return_null_when_revoked(): void
    {
        $superadmin = User::factory()->superadmin()->create();
        $account = User::factory()->create();
        $page = Page::factory()->create();
        Sanctum::actingAs($superadmin);

        $access = [
            'profile' => 'write',
            'design' => 'read',
            'links' => 'none',
            'support' => 'none',
            'analytics' => 'read',
            'can_change_slug' => true,
        ];

        $this
            ->putJson("/api/v1/accounts/{$account->id}/pages/{$page->id}/access", $access)
            ->assertOk()
            ->assertJsonPath('data.page_id', $page->id)
            ->assertJsonPath('data.profile', 'write')
            ->assertJsonMissingPath('data.user_id');

        $this
            ->putJson("/api/v1/accounts/{$account->id}/pages/{$page->id}/access", [
                ...array_fill_keys(['profile', 'design', 'links', 'support', 'analytics'], 'none'),
                'can_change_slug' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data', null);
    }

    public function test_superadmin_grants_instance_wide_legals_only_together_with_legal_edit(): void
    {
        $superadmin = User::factory()->superadmin()->create();
        $owner = User::factory()->owner()->withGlobalPermissions(['legal_create' => false, 'legal_edit' => false, 'legal_delete' => false])->create();
        Sanctum::actingAs($superadmin);
        $url = "/api/v1/accounts/{$owner->id}/permissions";
        $withEdit = ['legal' => ['create' => false, 'edit' => true, 'delete' => false], 'page_access' => []];
        $withoutEdit = ['legal' => ['create' => false, 'edit' => false, 'delete' => false], 'page_access' => []];

        $this->putJson($url, [...$withEdit, 'account_version' => $owner->fresh()->authentication_version, 'instance_wide_legals' => ['edit' => true]])
            ->assertOk()->assertJsonPath('data.global_instance_wide_legals_capabilities.edit', true);

        $this->putJson($url, [...$withEdit, 'account_version' => $owner->fresh()->authentication_version])
            ->assertOk()->assertJsonPath('data.global_instance_wide_legals_capabilities.edit', true);
        $this->assertTrue($owner->fresh()->globalPermissions->instance_wide_legals_edit);

        $this->putJson($url, [...$withoutEdit, 'account_version' => $owner->fresh()->authentication_version])
            ->assertOk()->assertJsonPath('data.global_instance_wide_legals_capabilities.edit', false);
        $this->assertFalse($owner->fresh()->globalPermissions->instance_wide_legals_edit);

        $this->putJson($url, [...$withoutEdit, 'account_version' => $owner->fresh()->authentication_version, 'instance_wide_legals' => ['edit' => true]])
            ->assertOk()->assertJsonPath('data.global_instance_wide_legals_capabilities.edit', false);
        $this->assertFalse($owner->fresh()->globalPermissions->instance_wide_legals_edit);

        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.global_instance_wide_legals_capabilities.edit', true);
    }

    public function test_unknown_instance_wide_legals_capabilities_are_rejected(): void
    {
        $superadmin = User::factory()->superadmin()->create();
        $owner = User::factory()->owner()->create();
        Sanctum::actingAs($superadmin);
        $this->putJson("/api/v1/accounts/{$owner->id}/permissions", [
            'account_version' => $owner->fresh()->authentication_version,
            'legal' => ['create' => false, 'edit' => true, 'delete' => false],
            'page_access' => [],
            'instance_wide_legals' => ['edit' => true, 'create' => true],
        ])->assertUnprocessable()->assertJsonValidationErrors('instance_wide_legals');
    }

    public function test_instance_wide_legals_permission_cannot_be_set_through_other_account_endpoints(): void
    {
        $superadmin = User::factory()->superadmin()->create();
        $owner = User::factory()->owner()->create();
        $employee = User::factory()->employee($owner)->create();
        $forbidden = [['instance_wide_legals' => null], ['instance_wide_legals_edit' => null]];

        Sanctum::actingAs($owner);
        foreach ($forbidden as $field) {
            $key = array_key_first($field);
            $this->putJson("/api/v1/employees/{$employee->id}/permissions", ['page_access' => [], ...$field])
                ->assertUnprocessable()->assertJsonValidationErrors($key);
            $this->putJson("/api/v1/employees/{$employee->id}", ['is_active' => true, ...$field])
                ->assertUnprocessable()->assertJsonValidationErrors($key);
            $this->putJson('/api/v1/security/identity', ['name' => $owner->name, 'email' => $owner->email, ...$field])
                ->assertUnprocessable()->assertJsonValidationErrors($key);
            $this->postJson('/api/v1/invitations', ['email' => "invite-{$key}@example.com", 'role' => 'employee', 'account_owner_id' => $owner->id, 'locale' => 'en', ...$field])
                ->assertUnprocessable()->assertJsonValidationErrors($key);
        }
        $this->putJson("/api/v1/employees/{$employee->id}/permissions", ['page_access' => [], 'instance_wide_legals' => ['edit' => true]])
            ->assertUnprocessable()->assertJsonValidationErrors('instance_wide_legals');

        Sanctum::actingAs($superadmin);
        foreach ($forbidden as $field) {
            $key = array_key_first($field);
            $this->putJson("/api/v1/accounts/{$owner->id}", $field)
                ->assertUnprocessable()->assertJsonValidationErrors($key);
            $this->postJson('/api/v1/accounts', [
                'name' => 'Owner',
                'email' => "owner-{$key}@example.com",
                'password' => 'password',
                'password_confirmation' => 'password',
                'role' => 'owner',
                ...$field,
            ])->assertUnprocessable()->assertJsonValidationErrors($key);
        }
        $this->putJson("/api/v1/accounts/{$owner->id}/permissions", [
            'account_version' => $owner->fresh()->authentication_version,
            'legal' => ['create' => false, 'edit' => true, 'delete' => false],
            'page_access' => [],
            'instance_wide_legals_edit' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('instance_wide_legals_edit');
        $this->assertFalse($owner->fresh()->effectiveGlobalInstanceWideLegalsCapabilities()['edit']);
    }
}
