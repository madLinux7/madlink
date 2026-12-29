<?php

declare(strict_types=1);

namespace Tests\Feature\ApiTokens;

use App\Enums\TokenAbility;
use App\Models\ApiToken;
use App\Models\Page;
use App\Models\PageAccess;
use App\Models\SecurityAudit;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\IssuesApiTokens;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class ApiTokenManagementTest extends TestCase
{
    use IssuesApiTokens;
    use RefreshDatabase;

    public function test_token_value_is_returned_once_and_works(): void
    {
        $owner = User::factory()->owner()->create();

        $created = $this->create($owner, ['name' => 'Laptop'])->assertCreated();
        $plain = $created->json('data.plain_text_token');
        $secret = explode('|', $plain)[1];
        $id = $created->json('data.token.id');

        $created
            ->assertJsonPath('data.token.name', 'Laptop')
            ->assertJsonPath('data.token.mirrors_global_permissions', true)
            ->assertJsonPath('data.token.mirrors_page_access', true)
            ->assertJsonPath('data.token.last_used_at', null);
        $this->assertStringNotContainsString($secret, $this->getJson('/api/v1/api-tokens')->assertOk()->content());
        $this->assertStringNotContainsString(
            $secret,
            $this->putJson("/api/v1/api-tokens/{$id}", $this->payload(updating: true))->assertOk()->content(),
        );
        $this->usingToken($plain)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.id', $owner->id);
        $this->asDashboard($owner)->getJson('/api/v1/api-tokens')->assertJsonPath('data.items.0.id', $id);
        $this->assertNotNull($this->getJson('/api/v1/api-tokens')->json('data.items.0.last_used_at'));
    }

    /** @return array<string, array{string, list<string>}> */
    public static function rightsByRole(): array
    {
        $owner = ['create_pages', 'delete_pages', 'manage_employees'];

        return [
            'employee' => ['employee', []],
            'account owner' => ['owner', $owner],
            'superadmin' => ['superadmin', array_column(TokenAbility::cases(), 'value')],
        ];
    }

    /** @param list<string> $grantable */
    #[DataProvider('rightsByRole')]
    public function test_every_role_manages_tokens_with_the_rights_it_holds(string $role, array $grantable): void
    {
        $user = match ($role) {
            'employee' => $this->withoutLegalRights(User::factory()->employee(User::factory()->owner()->create())),
            'owner' => $this->withoutLegalRights(User::factory()->owner()),
            'superadmin' => User::factory()->superadmin()->create(),
        };

        foreach (TokenAbility::cases() as $ability) {
            $response = $this->create($user, ['mirrors_global_permissions' => false, 'abilities' => [$ability->value]]);
            if (\in_array($ability->value, $grantable, true)) {
                $response->assertCreated();
                $this->assertContains($ability->value, $response->json('data.token.abilities'));
            } else {
                $response->assertUnprocessable()->assertJsonValidationErrors('abilities.0');
            }
        }
        $this->create($user)->assertCreated();
        $id = $this->getJson('/api/v1/api-tokens')->assertOk()->json('data.items.0.id');
        $this->putJson("/api/v1/api-tokens/{$id}", $this->payload(['name' => 'Renamed'], updating: true))
            ->assertOk()
            ->assertJsonPath('data.name', 'Renamed');
        $this->deleteJson("/api/v1/api-tokens/{$id}")->assertOk();
    }

    public function test_granted_account_rights_can_be_put_on_a_token(): void
    {
        $owner = User::factory()->owner()->withGlobalPermissions([
            'legal_create' => false, 'legal_edit' => true, 'legal_delete' => false, 'theme_install' => true,
            'infrastructure_edit' => true, 'instance_wide_legals_edit' => true,
        ])->create();
        $grantable = ['legal_edit', 'instance_wide_legals_edit', 'infrastructure_edit', 'theme_install'];

        $this->create($owner, ['mirrors_global_permissions' => false, 'abilities' => $grantable])
            ->assertCreated()
            ->assertJsonPath('data.token.abilities', $grantable);
        $this->create($owner, ['mirrors_global_permissions' => false, 'abilities' => ['legal_edit', 'legal_create', 'theme_uninstall']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['abilities.1', 'abilities.2'])
            ->assertJsonMissingValidationErrors('abilities.0');
    }

    public function test_legal_rights_include_the_smaller_ones(): void
    {
        $superadmin = User::factory()->superadmin()->create();
        $abilities = fn (string $ability): array => $this
            ->create($superadmin, ['mirrors_global_permissions' => false, 'abilities' => [$ability]])
            ->assertCreated()
            ->json('data.token.abilities');

        $this->assertSame(['legal_edit'], $abilities('legal_edit'));
        $this->assertSame(['legal_create', 'legal_edit'], $abilities('legal_create'));
        $this->assertSame(['legal_delete', 'legal_create', 'legal_edit'], $abilities('legal_delete'));
    }

    public function test_end_date_must_be_a_future_time_with_offset_or_null(): void
    {
        config(['app.timezone' => 'Europe/Berlin']);
        date_default_timezone_set('Europe/Berlin');
        $owner = User::factory()->owner()->create();
        $this->freezeSecond();
        $end = now()->addDays(90);

        try {
            foreach ([$end->copy()->utc()->format('Y-m-d\TH:i:s.v\Z'), $end->copy()->setTimezone('Asia/Tokyo')->toIso8601String()] as $value) {
                $created = $this->create($owner, ['expires_at' => $value])->assertCreated();
                $this->assertTrue($end->equalTo($created->json('data.token.expires_at')));
                $this->assertTrue($end->equalTo(ApiToken::query()->findOrFail($created->json('data.token.id'))->expires_at));
            }
            $this->create($owner, ['expires_at' => null])->assertCreated()->assertJsonPath('data.token.expires_at', null);
            foreach ([now()->subMinute()->toIso8601String(), now()->toIso8601String(), $end->format('Y-m-d H:i:s'), 'tomorrow', false] as $value) {
                $this->create($owner, ['expires_at' => $value])->assertUnprocessable()->assertJsonValidationErrors('expires_at');
            }
            $id = ApiToken::query()->value('id');
            $this->putJson("/api/v1/api-tokens/{$id}", $this->payload(['expires_at' => null], updating: true))
                ->assertUnprocessable()
                ->assertJsonValidationErrors('expires_at');
        } finally {
            date_default_timezone_set('UTC');
        }
    }

    public function test_page_levels_above_the_owners_are_refused_with_the_field_name(): void
    {
        $owner = User::factory()->owner()->create();
        $employee = User::factory()->employee($owner)->create();
        [$page, $hidden] = Page::factory()->count(2)->create(['owner_user_id' => $owner->id]);
        PageAccess::query()->create([
            'user_id' => $employee->id, 'page_id' => $page->id,
            'profile' => 'write', 'design' => 'read', 'links' => 'none', 'support' => 'none', 'analytics' => 'none', 'media' => 'read',
        ]);

        $this->create($employee, $this->pages($this->access($page, ['profile' => 'write', 'design' => 'read', 'media' => 'read'])))
            ->assertCreated()
            ->assertJsonPath('data.token.page_access.0.profile', 'write');
        $this->create($employee, $this->pages($this->access($page, [
            'profile' => 'read', 'design' => 'write', 'links' => 'read', 'media' => 'write', 'analytics' => 'read',
            'can_change_slug' => true, 'can_upload_images' => true,
        ])))->assertUnprocessable()->assertJsonValidationErrors([
            'page_access.0.design', 'page_access.0.links', 'page_access.0.media', 'page_access.0.analytics',
            'page_access.0.can_change_slug', 'page_access.0.can_upload_images',
        ])->assertJsonMissingValidationErrors('page_access.0.profile');
        $this->create($employee, $this->pages($this->access($page, ['profile' => 'read']), $this->access($hidden, ['profile' => 'read'])))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('page_access.1.page_id');
    }

    public function test_pages_of_other_accounts_need_manage_instance(): void
    {
        $superadmin = User::factory()->superadmin()->create();
        $foreign = $this->access(Page::factory()->create(['owner_user_id' => User::factory()->owner()]), ['links' => 'write']);

        $this->create($superadmin, $this->pages($foreign))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('page_access.0.page_id');
        $this->create($superadmin, [...$this->pages($foreign), 'abilities' => ['manage_instance']])
            ->assertCreated()
            ->assertJsonPath('data.token.page_access.0.page_id', $foreign['page_id']);
        $this->create(User::factory()->owner()->create(), $this->pages($foreign))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('page_access.0.page_id');
    }

    public function test_changed_permissions_apply_to_the_next_request(): void
    {
        $owner = User::factory()->owner()->create();
        [$pageA, $pageB] = Page::factory()->count(2)->create(['owner_user_id' => $owner->id]);
        $created = $this->create($owner, [
            ...$this->pages($this->access($pageA, ['links' => 'read']), $this->access($pageB, ['links' => 'read'])),
            'abilities' => ['delete_pages'],
        ])->assertCreated();
        $plain = $created->json('data.plain_text_token');
        $url = '/api/v1/api-tokens/'.$created->json('data.token.id');

        $this->usingToken($plain)->putJson("/api/v1/pages/{$pageA->slug}", ['title' => 'Changed'])->assertForbidden();
        $this->asDashboard($owner)->putJson($url, $this->payload([
            ...$this->pages($this->access($pageA, ['profile' => 'write']), $this->access($pageB)),
            'abilities' => ['delete_pages'],
        ], updating: true))->assertOk()->assertJsonCount(1, 'data.page_access');

        $this->usingToken($plain)->putJson("/api/v1/pages/{$pageA->slug}", ['title' => 'Changed'])->assertOk();
        $this->deleteJson("/api/v1/pages/{$pageB->slug}")->assertForbidden();

        $this
            ->asDashboard($owner)
            ->putJson($url, $this->payload(['page_access' => [$this->access($pageA, ['links' => 'read'])]], updating: true))
            ->assertOk()
            ->assertJsonPath('data.page_access', []);
        $this->assertDatabaseEmpty('api_token_page_access');
    }

    public function test_revoking_ends_access_and_the_audit_log_names_the_token_without_its_value(): void
    {
        $owner = User::factory()->owner()->create();
        $created = $this->create($owner, ['name' => 'Laptop']);
        $plain = $created->json('data.plain_text_token');
        $id = $created->json('data.token.id');

        $this->deleteJson("/api/v1/api-tokens/{$id}")->assertOk();

        $this->usingToken($plain)->getJson('/api/v1/me')->assertUnauthorized();
        $audits = SecurityAudit::query()->where('event', 'like', 'api_token.%')->orderBy('id')->get();
        $this->assertSame(['api_token.created', 'api_token.revoked'], $audits->pluck('event')->all());
        foreach ($audits as $audit) {
            $this->assertSame($owner->id, $audit->actor_user_id);
            $this->assertEquals(['api_token_id' => $id, 'name' => 'Laptop'], $audit->metadata);
        }
        $this->assertStringNotContainsString(explode('|', $plain)[1], $audits->toJson());
    }

    /** @return array<string, array{array<string, mixed>, array<string, mixed>, bool}> */
    public static function permissionChanges(): array
    {
        $adjusted = ['mirrors_global_permissions' => false, 'mirrors_page_access' => false];
        $page = static fn (array $rights): array => [...$adjusted, 'page_access' => [$rights]];

        return [
            'only a new name' => [$page(['links' => 'read']), $page(['links' => 'read']), false],
            'right ticked' => [[], ['abilities' => ['delete_pages']], true],
            'right unticked' => [['abilities' => ['delete_pages']], [], false],
            'global rights mirrored again' => [['mirrors_global_permissions' => false], [], true],
            'mirrored global rights adjusted' => [[], ['mirrors_global_permissions' => false, 'abilities' => ['create_pages']], false],
            'pages mirrored again' => [['mirrors_page_access' => false], [], true],
            'mirrored pages adjusted' => [[], $page(['links' => 'write']), false],
            'page added' => [$adjusted, $page(['links' => 'read']), true],
            'page level raised' => [$page(['links' => 'read']), $page(['links' => 'write']), true],
            'page level lowered' => [$page(['links' => 'write']), $page(['links' => 'read']), false],
            'address change allowed' => [$page(['links' => 'read']), $page(['links' => 'read', 'can_change_slug' => true]), true],
            'image upload allowed' => [$page(['links' => 'read']), $page(['links' => 'read', 'can_upload_images' => true]), true],
        ];
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    #[DataProvider('permissionChanges')]
    public function test_only_added_permissions_are_recorded_in_the_audit_log(array $before, array $after, bool $recorded): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $onPage = fn (array $input): array => [
            ...$input,
            'page_access' => array_map(fn (array $rights): array => $this->access($page, $rights), $input['page_access'] ?? []),
        ];
        $id = $this->create($owner, $onPage($before))->assertCreated()->json('data.token.id');

        $this
            ->putJson("/api/v1/api-tokens/{$id}", $this->payload([...$onPage($after), 'name' => 'Renamed'], updating: true))
            ->assertOk();

        $audits = SecurityAudit::query()->where('event', 'api_token.permissions_extended')->get();
        $this->assertCount($recorded ? 1 : 0, $audits);
        if ($recorded) {
            $this->assertSame([$owner->id, $owner->id], [$audits[0]->actor_user_id, $audits[0]->target_user_id]);
            $this->assertEquals(['api_token_id' => $id, 'name' => 'Renamed'], $audits[0]->metadata);
        }
    }

    public function test_token_of_another_user_is_not_found(): void
    {
        $token = ApiToken::factory()->create(['name' => 'Foreign']);

        $this->asDashboard(User::factory()->superadmin()->create());
        $this->getJson('/api/v1/api-tokens')->assertOk()->assertJsonPath('data.items', []);
        $this->putJson("/api/v1/api-tokens/{$token->id}", $this->payload(updating: true))->assertNotFound();
        $this->deleteJson("/api/v1/api-tokens/{$token->id}")->assertNotFound();

        $this->assertSame('Foreign', $token->fresh()?->name);
    }

    public function test_server_address_comes_from_the_configuration(): void
    {
        config(['app.url' => 'https://pages.example.com/', 'dashboard.origin' => null]);
        DB::table('global_settings')->where('key', 'mcp_server')->update(['value' => 'true']);
        $this->asDashboard(User::factory()->owner()->create());
        $address = fn (): string => $this
            ->withServerVariables(['HTTP_X_FORWARDED_HOST' => 'forged.example'])
            ->getJson('/api/v1/api-tokens')
            ->assertOk()
            ->json('data.mcp_url');

        $this->assertSame('https://pages.example.com/api/mcp', $address());
        config(['dashboard.origin' => 'https://dashboard.example.com']);
        $this->assertSame('https://dashboard.example.com/api/mcp', $address());
    }

    /** @param array<string, mixed> $data */
    private function create(User $user, array $data = []): TestResponse
    {
        return $this->asDashboard($user)->postJson('/api/v1/api-tokens', $this->payload($data));
    }

    private function asDashboard(User $user): static
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        Sanctum::actingAs($user);

        return $this;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function payload(array $data = [], bool $updating = false): array
    {
        return [
            'name' => 'Assistant',
            'mirrors_global_permissions' => true,
            'abilities' => [],
            'mirrors_page_access' => true,
            'page_access' => [],
            ...($updating ? [] : ['expires_at' => null]),
            ...$data,
        ];
    }

    /**
     * @param  array<string, string|bool>  ...$access
     * @return array<string, mixed>
     */
    private function pages(array ...$access): array
    {
        return ['mirrors_page_access' => false, 'page_access' => $access];
    }

    /**
     * @param  array<string, string|bool>  $grant
     * @return array<string, string|bool>
     */
    private function access(Page $page, array $grant = []): array
    {
        return [
            'page_id' => $page->id,
            ...array_fill_keys(PageAccess::AREAS, 'none'),
            'can_change_slug' => false,
            'can_upload_images' => false,
            ...$grant,
        ];
    }

    private function withoutLegalRights(UserFactory $factory): User
    {
        return $factory->withGlobalPermissions(['legal_create' => false, 'legal_edit' => false, 'legal_delete' => false])->create();
    }
}
