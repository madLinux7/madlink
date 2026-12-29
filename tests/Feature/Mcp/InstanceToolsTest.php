<?php

declare(strict_types=1);

namespace Tests\Feature\Mcp;

use App\Enums\TokenAbility;
use App\Models\Page;
use App\Models\PageAccess;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\CallsMcpTools;
use Tests\Concerns\EnablesMailFeatures;
use Tests\Concerns\IssuesApiTokens;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

final class InstanceToolsTest extends TestCase
{
    use CallsMcpTools;
    use EnablesMailFeatures;
    use IssuesApiTokens;
    use RefreshDatabase;

    private const array TOOLS = [
        'get_accounts', 'update_account', 'delete_account', 'move_employee', 'preview_page_transfer', 'transfer_page',
        'get_instance_settings', 'update_instance_settings', 'get_security_audit_log',
    ];

    private User $superadmin;

    private User $owner;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superadmin = User::factory()->superadmin()->create();
        $this->owner = User::factory()->owner()->create(['name' => 'Before']);
        $this->token = $this->plainToken($this->tokenFor($this->superadmin, TokenAbility::ManageInstance));
    }

    public function test_every_right_together_shows_all_tools(): void
    {
        $names = $this->toolNames($this->plainToken($this->tokenFor($this->superadmin, ...TokenAbility::cases())));

        $this->assertCount(44, $names);
        $this->assertSame($names, array_unique($names));
        $this->assertCount(28, $this->toolNames($this->plainToken($this->tokenFor($this->superadmin))));
        $this->owner->globalPermissions()->update([
            'theme_install' => true, 'theme_uninstall' => true, 'infrastructure_edit' => true, 'instance_wide_legals_edit' => true,
        ]);
        $this->assertCount(34, $this->toolNames($this->plainToken($this->tokenFor($this->owner, TokenAbility::DeletePages, TokenAbility::ManageEmployees))));
    }

    public function test_tools_need_the_tick_and_a_superadmin(): void
    {
        $this->assertSame([], array_intersect($this->toolNames($this->plainToken($this->tokenFor($this->superadmin))), self::TOOLS));
        $this->assertSame([], array_intersect($this->toolNames($this->plainToken($this->tokenFor($this->owner, TokenAbility::ManageInstance))), self::TOOLS));
    }

    public function test_accounts_are_listed_without_details_and_shown_with_them(): void
    {
        $page = Page::factory()->create(['owner_user_id' => $this->owner->id]);
        User::factory()->owner()->count(51)->create();

        $list = $this->toolResult($this->token, 'get_accounts');
        $this->assertSame([50, 53], [\count($list['accounts']), $list['pagination']['total']]);
        $this->assertCount(3, $this->toolResult($this->token, 'get_accounts', ['page_number' => 2])['accounts']);
        $this->assertArrayNotHasKey('permissions', $list['accounts'][0]);
        $this->assertSame([$this->owner->id], array_column($this->toolResult($this->token, 'get_accounts', ['search' => mb_strtoupper($this->owner->email)])['accounts'], 'id'));

        $account = $this->account($this->owner);
        $this->assertTrue($account['permissions']['legal_texts']['delete']);
        $this->assertSame($page->id, $account['pages'][0]['id']);
        $this->assertSame(1, $account['limits']['pages']['usage']);
        $this->assertSame(["pages: 1 ({$page->slug})"], $account['deletion_blocked_by']);
    }

    public function test_account_is_renamed_but_has_no_field_for_sign_in_data(): void
    {
        $change = ['id' => $this->owner->id, 'account_version' => $this->account($this->owner)['account_version'], 'name' => 'After'];

        foreach (['password' => 'secret-password', 'email' => 'other@example.com'] as $field => $value) {
            $this->assertStringContainsString("no argument named {$field}", $this->toolRefusal($this->token, 'update_account', [...$change, $field => $value]));
        }
        $this->assertSame('Before', $this->owner->fresh()?->name);
        $this->assertSame(['name and state'], $this->toolResult($this->token, 'update_account', $change)['saved']);
        $this->assertSame('After', $this->owner->fresh()?->name);
    }

    public function test_outdated_version_saves_nothing(): void
    {
        $version = $this->account($this->owner)['account_version'];
        $this->owner->increment('authentication_version');

        $refusal = $this->toolRefusal($this->token, 'update_account', [
            'id' => $this->owner->id, 'account_version' => $version, 'name' => 'After', 'permissions' => ['infrastructure_details' => true],
        ]);

        $this->assertStringContainsString('Nothing was saved', $refusal);
        $this->assertSame('Before', $this->owner->fresh()?->name);
        $this->assertFalse($this->owner->globalPermissions()->sole()->infrastructure_edit);
    }

    public function test_account_disabled_after_the_read_is_not_enabled_again(): void
    {
        $url = '/api/v1/accounts/'.$this->owner->id;
        $version = $this->owner->fresh()?->authentication_version;
        $this->usingToken($this->token);

        $this->putJson($url, ['is_active' => false, 'account_version' => $version])->assertOk();
        $this->putJson($url, ['is_active' => true, 'account_version' => $version])->assertConflict();
        $this->assertFalse($this->owner->fresh()?->is_active);
    }

    public function test_first_right_and_enabling_work_in_one_call_with_a_usable_version(): void
    {
        $page = Page::factory()->create(['owner_user_id' => $this->owner->id]);
        $employee = User::factory()->employee($this->owner)->disabled()->create();

        $saved = $this->toolResult($this->token, 'update_account', [
            'id' => $employee->id, 'account_version' => $employee->authentication_version, 'is_active' => true,
            'page_access' => [['page_id' => $page->id, 'links' => 'write']],
        ]);

        $this->assertSame([true, ['permissions', 'name and state']], [$saved['is_active'], $saved['saved']]);
        $this->assertTrue($employee->fresh()?->is_active);
        $this->assertSame($employee->fresh()?->authentication_version, $saved['account_version']);
        $this->toolResult($this->token, 'update_account', [
            'id' => $employee->id, 'account_version' => $saved['account_version'], 'permissions' => ['legal_texts' => ['edit' => true]],
        ]);
        $this->assertSame('write', PageAccess::query()->sole()->links->value);
        $this->assertTrue($employee->globalPermissions()->sole()->legal_edit);
    }

    public function test_refused_limit_reports_what_was_saved(): void
    {
        $refusal = $this->toolRefusal($this->token, 'update_account', [
            'id' => $this->owner->id, 'account_version' => $this->owner->authentication_version, 'name' => 'After',
            'limits' => ['pages' => ['mode' => 'custom']],
        ]);

        $this->assertStringContainsString('Saved: name and state. Not saved: limits.', $refusal);
        $this->assertSame('After', $this->owner->fresh()?->name);

        $this->toolResult($this->token, 'update_account', [
            'id' => $this->owner->id, 'account_version' => $this->owner->fresh()?->authentication_version, 'limits' => ['pages' => ['mode' => 'custom', 'value' => 3]],
        ]);
        $this->assertSame(3, $this->account($this->owner)['limits']['pages']['limit']);
    }

    public function test_deletion_names_what_blocks_it(): void
    {
        $page = Page::factory()->create(['owner_user_id' => $this->owner->id]);

        $this->assertStringContainsString("pages: 1 ({$page->slug})", $this->toolRefusal($this->token, 'delete_account', ['id' => $this->owner->id]));
        $page->delete();
        $this->toolResult($this->token, 'delete_account', ['id' => $this->owner->id]);
        $this->assertModelMissing($this->owner);
    }

    public function test_page_moves_only_with_a_current_confirmation(): void
    {
        $page = Page::factory()->create(['owner_user_id' => $this->owner->id]);
        $target = ['page_id' => $page->id, 'account_owner_id' => $this->superadmin->id];
        $confirmation = $this->toolResult($this->token, 'preview_page_transfer', $target)['confirmation'];
        $page->update(['title' => 'Changed']);

        $this->assertStringContainsString('preview_page_transfer', $this->toolRefusal($this->token, 'transfer_page', [...$target, 'confirmation' => $confirmation]));
        $this->assertSame($this->owner->id, $page->fresh()?->owner_user_id);

        $confirmation = $this->toolResult($this->token, 'preview_page_transfer', $target)['confirmation'];
        $this->toolResult($this->token, 'transfer_page', [...$target, 'confirmation' => $confirmation]);
        $this->assertSame($this->superadmin->id, $page->fresh()?->owner_user_id);
    }

    public function test_employee_moves_to_another_account(): void
    {
        $employee = User::factory()->employee($this->owner)->create();

        $this->toolResult($this->token, 'move_employee', ['id' => $employee->id, 'account_owner_id' => $this->superadmin->id]);

        $this->assertSame($this->superadmin->id, $employee->fresh()?->account_owner_id);
    }

    public function test_one_setting_changes_and_the_others_stay(): void
    {
        DB::table('global_settings')->updateOrInsert(['key' => 'strict_eu_compliance_mode'], ['value' => 'true']);

        $this->toolResult($this->token, 'update_instance_settings', ['central_legal_text_management' => true, 'limits' => ['max_image_dimension' => 900]]);

        $settings = $this->toolResult($this->token, 'get_instance_settings');
        $this->assertTrue($settings['stored']['strict_eu_compliance_mode']);
        $this->assertTrue($settings['stored']['central_legal_text_management']);
        $this->assertSame([], $settings['pages_with_generated_privacy_policy']);
        $this->assertTrue($settings['stored']['mcp_server']);
        $this->assertStringContainsString('name at least one value', $this->toolRefusal($this->token, 'update_instance_settings'));
        $this->assertStringContainsString('no argument named mcp_server', $this->toolRefusal($this->token, 'update_instance_settings', ['mcp_server' => false]));
        $this->assertStringContainsString('between 200 and 16383', $this->toolRefusal($this->token, 'update_instance_settings', ['limits' => ['max_image_dimension' => 5]]));
    }

    public function test_invitations_of_all_accounts_are_listed_and_the_event_is_in_the_log(): void
    {
        Notification::fake();
        $this->enableMailFeatures();

        $this->toolResult($this->token, 'send_invitation', ['email' => 'owner@example.com', 'locale' => 'de', 'role' => 'owner']);
        $page = Page::factory()->create(['owner_user_id' => $this->owner->id]);
        $both = $this->plainToken($this->tokenFor($this->superadmin, TokenAbility::ManageInstance, TokenAbility::ManageEmployees));
        $this->toolResult($both, 'send_invitation', ['email' => 'employee@example.com', 'locale' => 'de', 'role' => 'employee', 'account_owner_id' => $this->owner->id, 'page_access' => [['page_id' => $page->id, 'links' => 'read']]]);

        $listed = array_column($this->toolResult($this->token, 'get_accounts')['invitations'], 'account_owner_id', 'email');
        $this->assertEqualsCanonicalizing(['owner@example.com', 'employee@example.com'], array_keys($listed));
        $this->assertSame($this->owner->id, $listed['employee@example.com']);
        $this->assertContains('invitation.created', array_column($this->toolResult($this->token, 'get_security_audit_log')['items'], 'event'));
    }

    /** @return array<string, mixed> */
    private function account(User $user): array
    {
        return $this->toolResult($this->token, 'get_accounts', ['id' => $user->id]);
    }
}
