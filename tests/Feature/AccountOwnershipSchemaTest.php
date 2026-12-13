<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class AccountOwnershipSchemaTest extends TestCase
{
    use RefreshDatabase;

    private const string INSTANCE_LEGALS_MIGRATION = '2026_12_13_165649_add_instance_wide_legals.php';

    public function test_fresh_installation_allows_multiple_owners_with_the_correct_default_role(): void
    {
        $this->assertTrue(Schema::hasColumn('temporary_assets', 'original_name'));
        $this->assertSame(0, DB::table('users')->count());
        $this->assertSame(0, DB::table('pages')->count());
        DB::table('users')->insert([
            ['id' => '01KYSSS4SW7K4A09SB9AYJ0KD1', 'email' => 'one@example.com', 'name' => 'One'],
            ['id' => '01KYSSS4SW7K4A09SB9AYJ0KD2', 'email' => 'two@example.com', 'name' => 'Two'],
        ]);
        $this->assertSame(['owner', 'owner'], DB::table('users')->pluck('role')->all());
        $this->assertSame([null, null], DB::table('users')->pluck('account_owner_id')->all());
        $this->assertEmpty(DB::select('PRAGMA foreign_key_check'));
    }

    public function test_global_permissions_default_to_denied_and_cascade_with_the_user(): void
    {
        $owner = User::create(['name' => 'Owner', 'email' => 'owner@example.com']);

        $this->assertSame(['create' => false, 'edit' => false, 'delete' => false], $owner->effectiveGlobalLegalCapabilities());
        $this->assertSame(['install' => false, 'uninstall' => false], $owner->effectiveGlobalThemeCapabilities());
        $this->assertSame(['edit' => false], $owner->effectiveGlobalInfrastructureCapabilities());
        $this->assertSame(['edit' => false], $owner->effectiveGlobalInstanceWideLegalsCapabilities());

        $permissions = $owner->globalPermissions()->create([])->refresh();
        $this->assertFalse($permissions->legal_create);
        $this->assertFalse($permissions->legal_edit);
        $this->assertFalse($permissions->legal_delete);
        $this->assertFalse($permissions->theme_install);
        $this->assertFalse($permissions->theme_uninstall);
        $this->assertFalse($permissions->infrastructure_edit);
        $this->assertFalse($permissions->instance_wide_legals_edit);

        $owner->delete();
        $this->assertDatabaseMissing('global_user_permissions', ['user_id' => $owner->id]);
    }

    public function test_page_owner_is_required_by_the_initial_schema(): void
    {
        $this->expectException(QueryException::class);
        DB::table('pages')->insert(['id' => '01KYSSS4SW7K4A09SB9AYJ0KDA', 'slug' => 'unowned', 'title' => 'Unowned']);
    }

    public function test_page_ownership_prevents_deleting_the_owner(): void
    {
        $owner = '01KYSSS4SW7K4A09SB9AYJ0KD1';
        DB::table('users')->insert(['id' => $owner, 'email' => 'owner@example.com', 'name' => 'Owner']);
        DB::table('pages')->insert([
            'id' => '01KYSSS4SW7K4A09SB9AYJ0KDA',
            'slug' => 'owned',
            'title' => 'Owned',
            'owner_user_id' => $owner,
        ]);
        $this->expectException(QueryException::class);
        DB::table('users')->where('id', $owner)->delete();
    }

    public function test_employee_membership_prevents_deleting_the_owner(): void
    {
        $owner = '01KYSSS4SW7K4A09SB9AYJ0KD1';
        DB::table('users')->insert(['id' => $owner, 'email' => 'owner@example.com', 'name' => 'Owner']);
        DB::table('users')->insert([
            'id' => '01KYSSS4SW7K4A09SB9AYJ0KD2',
            'email' => 'employee@example.com',
            'name' => 'Employee',
            'role' => 'employee',
            'account_owner_id' => $owner,
        ]);
        $this->expectException(QueryException::class);
        DB::table('users')->where('id', $owner)->delete();
    }

    public function test_initial_schema_can_be_rolled_back_with_populated_ownership(): void
    {
        $originalConnection = config('database.default');
        config([
            'database.default' => 'ownership_rollback',
            'database.connections.ownership_rollback' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'foreign_key_constraints' => true,
            ],
        ]);
        try {
            $migration = require database_path('migrations/2026_07_28_155716_create_madlink_schema.php');
            $migration->up();
            $owner = '01KYSSS4SW7K4A09SB9AYJ0KD1';
            $page = '01KYSSS4SW7K4A09SB9AYJ0KDA';
            DB::table('users')->insert(['id' => $owner, 'email' => 'owner@example.com', 'name' => 'Owner']);
            DB::table('users')->insert([
                'id' => '01KYSSS4SW7K4A09SB9AYJ0KD2',
                'email' => 'employee@example.com',
                'name' => 'Employee',
                'role' => 'employee',
                'account_owner_id' => $owner,
            ]);
            DB::table('pages')->insert([
                'id' => $page,
                'slug' => 'owned',
                'title' => 'Owned',
                'owner_user_id' => $owner,
            ]);
            DB::table('users')->where('id', $owner)->update(['last_visited_page_id' => $page]);
            $migration->down();
            $this->assertSame([], Schema::getTableListing());
        } finally {
            config(['database.default' => $originalConnection]);
            DB::purge('ownership_rollback');
        }
    }

    public function test_initial_schema_allows_only_one_superadmin(): void
    {
        DB::table('users')->insert([
            'id' => '01KYSSS4SW7K4A09SB9AYJ0KD1',
            'email' => 'one@example.com',
            'name' => 'One',
            'role' => 'superadmin',
        ]);
        $this->expectException(QueryException::class);
        DB::table('users')->insert([
            'id' => '01KYSSS4SW7K4A09SB9AYJ0KD2',
            'email' => 'two@example.com',
            'name' => 'Two',
            'role' => 'superadmin',
        ]);
    }

    public function test_instance_wide_legals_capability_requires_legal_edit(): void
    {
        $withEdit = User::factory()->owner()->withGlobalPermissions(['legal_edit' => true, 'instance_wide_legals_edit' => true])->create();
        $withoutEdit = User::factory()->owner()->withGlobalPermissions([
            'legal_create' => false,
            'legal_edit' => false,
            'legal_delete' => false,
            'instance_wide_legals_edit' => true,
        ])->create();
        $superadmin = User::factory()->superadmin()->withGlobalPermissions(['instance_wide_legals_edit' => false])->create();

        $this->assertSame(['edit' => true], $withEdit->effectiveGlobalInstanceWideLegalsCapabilities());
        $this->assertSame(['edit' => false], $withoutEdit->effectiveGlobalInstanceWideLegalsCapabilities());
        $this->assertSame(['edit' => true], $superadmin->effectiveGlobalInstanceWideLegalsCapabilities());
    }

    public function test_instance_wide_legals_migration_refuses_pages_on_reserved_legal_paths(): void
    {
        $owner = User::factory()->owner()->create();
        DB::table('pages')->insert([
            'id' => '01KYSSS4SW7K4A09SB9AYJ0KDA',
            'slug' => 'Impressum',
            'title' => 'Hidden',
            'owner_user_id' => $owner->id,
            'theme' => 'missing-theme',
            'is_published' => false,
        ]);
        $migration = require database_path('migrations/'.self::INSTANCE_LEGALS_MIGRATION);
        $migration->down();

        try {
            $migration->up();
            $this->fail('The migration accepted a page on a reserved legal path.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Impressum', $exception->getMessage());
        }
        $this->assertFalse(Schema::hasColumn('legals', 'instance_wide'));

        DB::table('pages')->delete();
        $migration->up();
        $this->assertTrue(Schema::hasColumn('legals', 'instance_wide'));
        $this->assertTrue(Schema::hasColumn('global_user_permissions', 'instance_wide_legals_edit'));
    }
}
