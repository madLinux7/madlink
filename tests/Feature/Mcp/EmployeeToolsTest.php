<?php

declare(strict_types=1);

namespace Tests\Feature\Mcp;

use App\Enums\TokenAbility;
use App\Models\Invitation;
use App\Models\Page;
use App\Models\PageAccess;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\CallsMcpTools;
use Tests\Concerns\EnablesMailFeatures;
use Tests\Concerns\IssuesApiTokens;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

final class EmployeeToolsTest extends TestCase
{
    use CallsMcpTools;
    use EnablesMailFeatures;
    use IssuesApiTokens;
    use RefreshDatabase;

    private User $owner;

    private User $employee;

    private Page $pageA;

    private Page $pageB;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->owner()->create();
        $this->employee = User::factory()->employee($this->owner)->create();
        [$this->pageA, $this->pageB] = Page::factory()->count(2)->create(['owner_user_id' => $this->owner->id]);
        foreach ([$this->pageA, $this->pageB] as $page) {
            PageAccess::query()->create(['page_id' => $page->id, 'user_id' => $this->employee->id, 'links' => 'write', 'design' => 'read']);
        }
        $this->token = $this->plainToken($this->tokenFor($this->owner, TokenAbility::ManageEmployees));
    }

    public function test_one_area_changes_and_everything_else_stays(): void
    {
        $listed = $this->toolResult($this->token, 'list_employees')['employees'][0];
        $this->assertSame([$this->employee->id, 2], [$listed['id'], \count($listed['page_access'])]);
        $change = ['id' => $listed['id'], 'account_version' => $listed['account_version'], 'page_access' => [['page_id' => $this->pageA->id, 'links' => 'read']]];

        $saved = $this->toolResult($this->token, 'update_employee', $change);

        $this->assertAccess($this->pageA, ['read', 'read']);
        $this->assertAccess($this->pageB, ['write', 'read']);
        $this->assertStringContainsString('changed', $this->toolRefusal($this->token, 'update_employee', $change));
        $this->assertFalse($this->toolResult($this->token, 'update_employee', [
            'id' => $listed['id'], 'account_version' => $saved['account_version'], 'is_active' => false,
        ])['is_active']);
        $this->assertAccess($this->pageB, ['write', 'read']);
    }

    public function test_token_cannot_hand_out_more_than_it_holds_and_leaves_other_pages_alone(): void
    {
        $this->employee->pageAccesses()->where('page_id', $this->pageA->id)->update(['links' => 'none']);
        $token = $this->plainToken($this->tokenFor($this->owner, TokenAbility::ManageEmployees)->onPage($this->pageA, ['links' => 'read']));
        $change = fn (string $level): array => [
            'id' => $this->employee->id,
            'account_version' => $this->employee->fresh()?->authentication_version,
            'page_access' => [['page_id' => $this->pageA->id, 'links' => $level]],
        ];

        $this->assertStringContainsString('does not hold links write', $this->toolRefusal($token, 'update_employee', $change('write')));
        $this->toolResult($token, 'update_employee', $change('read'));

        $this->assertAccess($this->pageA, ['read', 'read']);
        $this->assertAccess($this->pageB, ['write', 'read']);
    }

    public function test_invitation_is_sent_resent_and_revoked(): void
    {
        Notification::fake();
        $this->enableMailFeatures();
        $invitation = $this->toolResult($this->token, 'send_invitation', [
            'email' => 'new@example.com', 'locale' => 'en', 'role' => 'employee', 'page_access' => [['page_id' => $this->pageA->id, 'links' => 'write']],
        ]);
        $this->assertSame($this->owner->id, $invitation['account_owner_id']);
        $this->assertSame(['write', 'none'], [$invitation['page_access'][0]['links'], $invitation['page_access'][0]['profile']]);
        $this->assertSame([$invitation['id']], array_column($this->toolResult($this->token, 'list_employees')['invitations'], 'id'));

        $this->toolResult($this->token, 'change_invitation', ['id' => $invitation['id'], 'action' => 'resend']);
        Notification::assertCount(2);
        $this->assertSame('revoked', $this->toolResult($this->token, 'change_invitation', ['id' => $invitation['id'], 'action' => 'revoke'])['status']);

        $refusal = $this->toolRefusal($this->token, 'send_invitation', ['email' => 'owner@example.com', 'locale' => 'en', 'role' => 'owner']);
        $this->assertStringContainsString('"Manage instance" to invite an account owner', $refusal);
        $this->assertSame(1, Invitation::query()->count());
    }

    public function test_employee_is_removed_but_not_one_of_another_account(): void
    {
        $stranger = User::factory()->employee(User::factory()->owner()->create())->create();

        $this->toolRefusal($this->token, 'remove_employee', ['id' => $stranger->id]);
        $this->assertStringContainsString('list_employees', $this->toolRefusal($this->token, 'update_employee', ['id' => $stranger->id, 'account_version' => 1]));
        $this->toolResult($this->token, 'remove_employee', ['id' => $this->employee->id]);

        $this->assertModelExists($stranger);
        $this->assertModelMissing($this->employee);
    }

    public function test_tools_need_their_tick(): void
    {
        $tools = ['list_employees', 'update_employee', 'remove_employee', 'send_invitation', 'change_invitation'];

        $this->assertSame($tools, array_values(array_intersect($this->toolNames($this->token), $tools)));
        $this->assertSame([], array_intersect($this->toolNames($this->plainToken($this->tokenFor($this->owner))), $tools));
    }

    /** @param array{string, string} $levels links and design */
    private function assertAccess(Page $page, array $levels): void
    {
        $access = $this->employee->pageAccesses()->where('page_id', $page->id)->sole();
        $this->assertSame($levels, [$access->links->value, $access->design->value]);
    }
}
