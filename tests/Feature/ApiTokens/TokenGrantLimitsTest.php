<?php

declare(strict_types=1);

namespace Tests\Feature\ApiTokens;

use App\Enums\TokenAbility;
use App\Models\Invitation;
use App\Models\Page;
use App\Models\PageAccess;
use App\Models\User;
use Database\Factories\ApiTokenFactory;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use SensitiveParameter;
use Tests\Concerns\EnablesMailFeatures;
use Tests\Concerns\IssuesApiTokens;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class TokenGrantLimitsTest extends TestCase
{
    use EnablesMailFeatures;
    use IssuesApiTokens;
    use RefreshDatabase;

    private User $owner;

    private User $employee;

    private Page $pageA;

    private Page $pageB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->owner()->create();
        $this->employee = User::factory()->employee($this->owner)->withGlobalPermissions([
            'legal_create' => false, 'legal_edit' => false, 'legal_delete' => false,
        ])->create();
        [$this->pageA, $this->pageB] = Page::factory()->count(2)->create(['owner_user_id' => $this->owner->id])->all();
    }

    public function test_token_cannot_give_more_than_it_holds_on_a_page(): void
    {
        $token = $this->plainToken($this->employeeToken(['links' => 'read']));

        $this
            ->savePermissions($token, [$this->access($this->pageA, ['links' => 'write'])])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('page_access.0.links');
        $this
            ->savePermissions($token, [$this->access($this->pageA, ['can_change_slug' => true])])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('page_access.0.can_change_slug');
        $this
            ->savePermissions($token, [$this->access($this->pageB, ['links' => 'read'])])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('page_access.0.links');
        $this->assertSame(0, $this->employee->pageAccesses()->count());

        $this->savePermissions($token, [$this->access($this->pageA, ['links' => 'read'])])->assertOk();
        $this->assertStored($this->pageA, ['links' => 'read']);
    }

    public function test_page_outside_the_token_stays_as_it_was(): void
    {
        $this->store($this->pageA, ['links' => 'read', 'profile' => 'read']);
        $this->store($this->pageB, ['links' => 'write', 'can_change_slug' => true]);
        $token = $this->plainToken($this->employeeToken(['links' => 'write']));

        $this->savePermissions($token, [$this->access($this->pageA, ['links' => 'write'])])->assertOk();
        $this->assertStored($this->pageA, ['links' => 'write', 'profile' => 'read']);
        $this->assertStored($this->pageB, ['links' => 'write', 'can_change_slug' => true]);

        $this->savePermissions($token, [
            $this->access($this->pageA, ['links' => 'none']),
            $this->access($this->pageB, ['links' => 'none']),
        ])->assertOk();
        $this->assertStored($this->pageA, ['profile' => 'read']);
        $this->assertStored($this->pageB, ['links' => 'write', 'can_change_slug' => true]);
    }

    public function test_stronger_existing_right_stays_and_the_save_succeeds(): void
    {
        $this->store($this->pageA, ['links' => 'write', 'media' => 'write']);
        $token = $this->plainToken($this->employeeToken(['links' => 'read', 'design' => 'read']));

        $this->savePermissions($token, [$this->access($this->pageA, ['links' => 'read', 'design' => 'read'])])->assertOk();

        $this->assertStored($this->pageA, ['links' => 'write', 'media' => 'write', 'design' => 'read']);
    }

    public function test_page_access_without_a_media_value_keeps_the_stored_one(): void
    {
        $this->store($this->pageA, ['links' => 'read', 'media' => 'write']);
        $token = $this->plainToken($this->employeeToken(['links' => 'write', 'media' => 'write']));

        $this->savePermissions($token, [array_diff_key($this->access($this->pageA, ['links' => 'write']), ['media' => 0])])->assertOk();

        $this->assertStored($this->pageA, ['links' => 'write', 'media' => 'write']);
    }

    public function test_single_page_save_follows_the_same_limits(): void
    {
        $superadmin = User::factory()->superadmin()->create();
        $this->store($this->pageA, ['links' => 'write']);
        $this->store($this->pageB, ['links' => 'write']);
        $token = $this->plainToken($this->tokenFor($superadmin, TokenAbility::ManageInstance)
            ->onPage($this->pageA, ['design' => 'read']));
        $save = fn (array $grant): TestResponse => $this->usingToken($token)->putJson(
            "/api/v1/accounts/{$this->employee->id}/pages/{$this->pageA->id}/access",
            $this->access($this->pageA, $grant),
        );

        $save(['design' => 'write'])->assertUnprocessable();
        $save(['design' => 'read'])->assertOk();

        $this->assertStored($this->pageA, ['links' => 'write', 'design' => 'read']);
        $this->assertStored($this->pageB, ['links' => 'write']);
    }

    public function test_enabling_is_refused_while_the_stored_rights_exceed_the_token(): void
    {
        $this->store($this->pageA, ['links' => 'write']);
        $this->employee->update(['is_active' => false]);
        $weak = $this->plainToken($this->employeeToken(['links' => 'read']));
        $strong = $this->plainToken($this->employeeToken(['links' => 'write']));
        $url = "/api/v1/employees/{$this->employee->id}";

        $this->usingToken($weak)->putJson($url, ['is_active' => true])->assertForbidden();
        $this->usingToken($weak)->putJson($url.'/permissions', ['page_access' => [], 'is_active' => true])->assertForbidden();
        $this->assertFalse($this->employee->fresh()?->is_active);
        $this->usingToken($weak)->putJson($url, ['is_active' => false])->assertOk();

        $this->usingToken($strong)->putJson($url, ['is_active' => true])->assertOk();
        $this->assertTrue($this->employee->fresh()?->is_active);
    }

    public function test_enabling_checks_stored_legal_rights_too(): void
    {
        $this->employee->globalPermissions()->update(['legal_edit' => true]);
        $this->employee->update(['is_active' => false]);
        $url = "/api/v1/employees/{$this->employee->id}";

        $this
            ->usingToken($this->tokenFor($this->owner, TokenAbility::ManageEmployees)->adjustedGlobally())
            ->putJson($url, ['is_active' => true])
            ->assertForbidden();
        $this
            ->usingToken($this->tokenFor($this->owner, TokenAbility::ManageEmployees, TokenAbility::LegalEdit)->adjustedGlobally())
            ->putJson($url, ['is_active' => true])
            ->assertOk();
    }

    public function test_invitations_are_limited_when_sent_and_when_sent_again(): void
    {
        Notification::fake();
        $this->enableMailFeatures();
        $weak = $this->plainToken($this->employeeToken(['links' => 'read']));
        $strong = $this->plainToken($this->employeeToken(['links' => 'write']));
        $invite = fn (string $token): TestResponse => $this->usingToken($token)->postJson('/api/v1/invitations', [
            'email' => 'new@example.com', 'role' => 'employee', 'account_owner_id' => $this->owner->id, 'locale' => 'en',
            'page_access' => [$this->access($this->pageA, ['links' => 'write'])],
        ]);

        $invite($weak)->assertUnprocessable()->assertJsonValidationErrors('page_access.0.links');
        $this->assertDatabaseEmpty('invitations');
        $id = $invite($strong)->assertCreated()->json('data.id');
        $hash = Invitation::query()->sole()->token_hash;

        $this->usingToken($weak)->postJson("/api/v1/invitations/{$id}/resend")->assertUnprocessable();
        $this->assertSame($hash, Invitation::query()->sole()->token_hash);
        $this->usingToken($strong)->postJson("/api/v1/invitations/{$id}/resend")->assertOk();
    }

    public function test_account_rights_the_token_lacks_can_neither_be_given_nor_taken(): void
    {
        $superadmin = User::factory()->superadmin()->create();
        $account = User::factory()->owner()->withGlobalPermissions([
            'legal_create' => false, 'legal_edit' => false, 'legal_delete' => false,
        ])->create();
        $save = function (ApiTokenFactory $token, array $data) use ($account): TestResponse {
            return $this->usingToken($token)->putJson("/api/v1/accounts/{$account->id}/permissions", [
                'account_version' => $account->fresh()->authentication_version,
                'legal' => ['create' => false, 'edit' => false, 'delete' => false],
                'page_access' => [],
                ...$data,
            ]);
        };
        $without = fn (): ApiTokenFactory => $this->tokenFor($superadmin, TokenAbility::ManageInstance)->adjustedGlobally();
        $with = fn (TokenAbility ...$rights): ApiTokenFactory => $this
            ->tokenFor($superadmin, TokenAbility::ManageInstance, ...$rights)
            ->adjustedGlobally();

        foreach ([
            'legal_edit' => ['legal' => ['create' => false, 'edit' => true, 'delete' => false]],
            'infrastructure_edit' => ['infrastructure' => ['edit' => true]],
            'theme_install' => ['themes' => ['install' => true]],
        ] as $right => $data) {
            $save($without(), $data)->assertUnprocessable()->assertJsonValidationErrors($right);
            $save($with(TokenAbility::from($right)), $data)->assertOk();
            $this->assertTrue($account->globalPermissions()->sole()->{$right});
        }

        $everythingOff = ['infrastructure' => ['edit' => false], 'themes' => ['install' => false, 'uninstall' => false]];
        $save($without(), $everythingOff)->assertOk();
        $kept = $account->globalPermissions()->sole();
        $this->assertTrue($kept->legal_edit && $kept->infrastructure_edit && $kept->theme_install);

        $save($with(TokenAbility::LegalEdit, TokenAbility::InfrastructureEdit, TokenAbility::ThemeInstall), $everythingOff)->assertOk();
        $removed = $account->globalPermissions()->sole();
        $this->assertFalse($removed->legal_edit || $removed->infrastructure_edit || $removed->theme_install);
    }

    public function test_kept_right_keeps_the_right_to_edit_legal_texts(): void
    {
        $superadmin = User::factory()->superadmin()->create();
        $rights = ['legal_create' => false, 'legal_edit' => true, 'legal_delete' => false, 'instance_wide_legals_edit' => true];
        $account = User::factory()->owner()->withGlobalPermissions($rights)->create();

        $this
            ->usingToken($this->tokenFor($superadmin, TokenAbility::ManageInstance, TokenAbility::LegalEdit)->adjustedGlobally())
            ->putJson("/api/v1/accounts/{$account->id}/permissions", [
                'account_version' => $account->authentication_version,
                'legal' => ['create' => false, 'edit' => false, 'delete' => false],
                'page_access' => [],
            ])
            ->assertOk();

        $this->assertSame($rights, $account->globalPermissions()->sole()->only(array_keys($rights)));
    }

    public function test_dashboard_session_removes_any_access_by_leaving_it_out(): void
    {
        $this->store($this->pageA, ['links' => 'write']);
        $this->store($this->pageB, ['links' => 'write']);
        Sanctum::actingAs($this->owner);

        $this->putJson("/api/v1/employees/{$this->employee->id}/permissions", [
            'page_access' => [$this->access($this->pageA, ['links' => 'read'])],
        ])->assertOk();

        $this->assertStored($this->pageA, ['links' => 'read']);
        $this->assertSame(1, $this->employee->pageAccesses()->count());
    }

    /** @param array<string, string|bool> $grant */
    private function employeeToken(array $grant): ApiTokenFactory
    {
        return $this->tokenFor($this->owner, TokenAbility::ManageEmployees)->onPage($this->pageA, $grant);
    }

    /** @param list<array<string, string|bool>> $access */
    private function savePermissions(#[SensitiveParameter] string $token, array $access): TestResponse
    {
        return $this->usingToken($token)->putJson("/api/v1/employees/{$this->employee->id}/permissions", ['page_access' => $access]);
    }

    /** @param array<string, string|bool> $grant */
    private function store(Page $page, array $grant): void
    {
        PageAccess::query()->create(['user_id' => $this->employee->id, ...$this->access($page, $grant)]);
    }

    /** @param array<string, string|bool> $grant */
    private function assertStored(Page $page, array $grant): void
    {
        $this->assertEquals(
            $this->access($page, $grant),
            collect($this->employee->pageAccesses()->whereBelongsTo($page)->sole()->toArray())
                ->only(['page_id', ...PageAccess::AREAS, 'can_change_slug'])
                ->all(),
        );
    }

    /**
     * @param  array<string, string|bool>  $grant
     * @return array<string, string|bool>
     */
    private function access(Page $page, array $grant): array
    {
        return ['page_id' => $page->id, ...array_fill_keys(PageAccess::AREAS, 'none'), 'can_change_slug' => false, ...$grant];
    }
}
