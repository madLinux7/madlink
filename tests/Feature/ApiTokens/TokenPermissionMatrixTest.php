<?php

declare(strict_types=1);

namespace Tests\Feature\ApiTokens;

use App\Enums\TokenAbility;
use App\Models\ApiToken;
use App\Models\Legal;
use App\Models\Media;
use App\Models\Page;
use App\Models\PageAccess;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use SensitiveParameter;
use Tests\Concerns\EnablesMailFeatures;
use Tests\Concerns\IssuesApiTokens;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class TokenPermissionMatrixTest extends TestCase
{
    use EnablesMailFeatures;
    use IssuesApiTokens;
    use RefreshDatabase;

    /** @return array<string, array{array<string, string|bool>}> */
    public static function pageGrants(): array
    {
        return [
            'nothing on the page' => [[]],
            'profile read' => [['profile' => 'read']],
            'profile write' => [['profile' => 'write']],
            'design read' => [['design' => 'read']],
            'design write' => [['design' => 'write']],
            'links read' => [['links' => 'read']],
            'links write' => [['links' => 'write']],
            'support read' => [['support' => 'read']],
            'support write' => [['support' => 'write']],
            'analytics read' => [['analytics' => 'read']],
            'media read' => [['media' => 'read']],
            'media write' => [['media' => 'write']],
            'address' => [['can_change_slug' => true]],
        ];
    }

    /** @param array<string, string|bool> $grant */
    #[DataProvider('pageGrants')]
    public function test_adjusted_token_does_on_a_page_what_an_employee_with_the_same_grant_does(array $grant): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $employee = User::factory()->employee($owner)->create();
        $this->grantAccess($employee, $page, $grant);

        Sanctum::actingAs($employee);
        $expected = $this->reachableOn($page);

        $this->app['auth']->forgetGuards();
        $this->usingToken($this->tokenFor($owner)->onPage($page, $grant));
        $this->assertSame($expected, $this->reachableOn($page));

        $this->usingToken($this->tokenFor($employee)->onPage($page, $this->everything()));
        $this->assertSame($expected, $this->reachableOn($page), 'The token exceeds its owner.');

        $this->usingToken($this->tokenFor($employee));
        $this->assertSame($expected, $this->reachableOn($page), 'The mirrored token differs from its owner.');
    }

    /** @return array<string, array{TokenAbility}> */
    public static function abilities(): array
    {
        return array_reduce(
            TokenAbility::cases(),
            static fn (array $cases, TokenAbility $ability): array => [...$cases, $ability->value => [$ability]],
            [],
        );
    }

    #[DataProvider('abilities')]
    public function test_adjusted_token_needs_each_global_right(TokenAbility $ability): void
    {
        $superadmin = $this->superadmin();
        $others = array_filter(TokenAbility::cases(), static fn (TokenAbility $other): bool => ! \in_array(
            $other,
            [$ability, ...self::impliedBy($ability)],
            true,
        ));

        $this->usingToken($this->tokenFor($superadmin, ...$others)->adjustedGlobally());
        $this->requestNeeding($ability, $superadmin)->assertForbidden();

        $this->usingToken($this->tokenFor($superadmin, $ability, ...self::requiredBy($ability))->adjustedGlobally());
        $this->assertNotContains($this->requestNeeding($ability, $superadmin)->status(), [401, 403]);
    }

    #[DataProvider('abilities')]
    public function test_only_the_ticked_rights_are_missing_on_a_mirrored_token(TokenAbility $ability): void
    {
        $superadmin = $this->superadmin();

        $this->usingToken($this->tokenFor($superadmin));
        $status = $this->requestNeeding($ability, $superadmin)->status();
        $this->assertSame($ability->needsTick(), $status === 403);

        if ($ability->needsTick()) {
            $this->usingToken($this->tokenFor($superadmin, $ability));
            $this->requestNeeding($ability, $superadmin)->assertSuccessful();
        }
    }

    public function test_token_with_every_right_gives_an_employee_none_the_account_lacks(): void
    {
        $owner = User::factory()->owner()->create();
        $employee = User::factory()->employee($owner)->withGlobalPermissions([
            'legal_create' => false, 'legal_edit' => false, 'legal_delete' => false,
        ])->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $this->grantAccess($employee, $page, ['profile' => 'read']);
        $token = $this->plainToken($this->tokenFor($employee, ...TokenAbility::cases())->adjustedGlobally());

        foreach (TokenAbility::cases() as $ability) {
            $this->usingToken($token);
            $this->requestNeeding($ability, $owner)->assertForbidden();
        }
    }

    public function test_legal_rights_on_a_token_imply_each_other_like_on_an_account(): void
    {
        $superadmin = $this->superadmin();
        $capabilities = fn (TokenAbility ...$abilities): array => $this
            ->usingToken($this->tokenFor($superadmin, ...$abilities)->adjustedGlobally())
            ->getJson('/api/v1/me')
            ->assertOk()
            ->json('data.global_legal_capabilities');

        $this->assertSame(['create' => false, 'edit' => false, 'delete' => false], $capabilities());
        $this->assertSame(['create' => false, 'edit' => true, 'delete' => false], $capabilities(TokenAbility::LegalEdit));
        $this->assertSame(['create' => true, 'edit' => true, 'delete' => false], $capabilities(TokenAbility::LegalCreate));
        $this->assertSame(['create' => true, 'edit' => true, 'delete' => true], $capabilities(TokenAbility::LegalDelete));
    }

    public function test_mirrored_token_without_the_delete_tick_can_unpublish_but_not_delete(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id, 'is_published' => true]);
        $this->usingToken($this->tokenFor($owner));

        $this->deleteJson("/api/v1/pages/{$page->slug}")->assertForbidden();
        $this->putJson("/api/v1/pages/{$page->slug}", ['is_published' => false])->assertOk();

        $this->assertModelExists($page);
        $this->assertFalse($page->fresh()?->is_published);
    }

    public function test_superadmin_token_without_manage_instance_stays_in_the_own_account(): void
    {
        $superadmin = $this->superadmin();
        $ownPage = Page::factory()->create(['owner_user_id' => $superadmin->id]);
        $foreignPage = Page::factory()->create(['owner_user_id' => User::factory()->owner()]);

        foreach ([
            $this->tokenFor($superadmin, TokenAbility::DeletePages, TokenAbility::ManageEmployees),
            $this->tokenFor($superadmin, TokenAbility::DeletePages)->onPage($foreignPage, $this->everything()),
        ] as $token) {
            $this->usingToken($token);
            $this->getJson("/api/v1/pages/{$foreignPage->slug}")->assertForbidden();
            $this->putJson("/api/v1/pages/{$foreignPage->slug}", ['title' => 'Changed'])->assertForbidden();
            $this->deleteJson("/api/v1/pages/{$foreignPage->slug}")->assertForbidden();
            $this->getJson('/api/v1/themes/updates')->assertForbidden();
            $this->getJson('/api/v1/accounts')->assertForbidden();
            $this->assertNotContains($foreignPage->slug, $this->getJson('/api/v1/pages')->assertOk()->json('data.*.slug'));
        }

        $this->usingToken($this->tokenFor($superadmin));
        $this->putJson("/api/v1/pages/{$ownPage->slug}", ['title' => 'Changed'])->assertOk();
        $this->getJson('/api/v1/pages')->assertJsonPath('data.*.slug', [$ownPage->slug]);
        $this->getJson('/api/v1/me')->assertJsonPath('data.navigation.account_management', false);
    }

    /** @return array<string, array{string, string}> */
    public static function instanceRoutes(): array
    {
        $routes = [
            ['GET', 'settings/global'],
            ['PUT', 'settings/global'],
            ['GET', 'settings/global/legal-management-impact'],
            ['GET', 'audits'],
            ['GET', 'accounts'],
            ['GET', 'accounts/{account}'],
            ['PUT', 'accounts/{account}'],
            ['PUT', 'accounts/{account}/permissions'],
            ['GET', 'accounts/{account}/limits'],
            ['PUT', 'accounts/{account}/limits'],
            ['GET', 'accounts/{account}/deletion-preview'],
            ['PUT', 'accounts/{employee}/membership'],
            ['PUT', 'accounts/{employee}/pages/{page}/access'],
            ['DELETE', 'accounts/{employee}'],
            ['POST', 'page-assignments/{page}/preview'],
            ['PUT', 'page-assignments/{page}'],
            ['GET', 'themes/diagnostics'],
            ['GET', 'themes/updates'],
            ['POST', 'themes/updates/search'],
            ['POST', 'themes/updates/apply'],
            ['POST', 'themes/updates/aviditas/apply'],
        ];

        return array_combine(array_map(static fn (array $route): string => implode(' ', $route), $routes), $routes);
    }

    #[DataProvider('instanceRoutes')]
    public function test_instance_functions_need_manage_instance(string $method, string $path): void
    {
        $superadmin = $this->superadmin();
        $account = User::factory()->owner()->create();
        $employee = User::factory()->employee($account)->create();
        $page = Page::factory()->create(['owner_user_id' => $account->id]);
        $uri = '/api/v1/'.strtr($path, [
            '{account}' => $account->id, '{employee}' => $employee->id, '{page}' => $page->id,
        ]);
        $rights = array_filter(
            TokenAbility::cases(),
            static fn (TokenAbility $ability): bool => $ability !== TokenAbility::ManageInstance,
        );

        $this->usingToken($this->tokenFor($superadmin, ...$rights))->json($method, $uri)->assertForbidden();
        $status = $this->usingToken($this->tokenFor($superadmin, TokenAbility::ManageInstance))->json($method, $uri)->status();
        $this->assertNotContains($status, [401, 403, 404]);
    }

    public function test_employee_permissions_offer_instance_rights_only_with_manage_instance(): void
    {
        $superadmin = $this->superadmin();
        $employee = User::factory()->employee($superadmin)->create();
        $page = Page::factory()->create(['owner_user_id' => $superadmin->id]);
        $this->grantAccess($employee, $page, ['profile' => 'read']);

        $this
            ->usingToken($this->tokenFor($superadmin, TokenAbility::ManageEmployees))
            ->putJson("/api/v1/employees/{$employee->id}/permissions", ['page_access' => [], 'infrastructure' => ['edit' => true]])
            ->assertUnprocessable();
        $this->assertFalse($employee->globalPermissions()->sole()->infrastructure_edit);
    }

    public function test_manage_instance_with_selected_pages_reaches_only_those(): void
    {
        $superadmin = $this->superadmin();
        $ownPage = Page::factory()->create(['owner_user_id' => $superadmin->id]);
        [$selected, $other] = Page::factory()->count(2)->create(['owner_user_id' => User::factory()->owner()]);
        $token = $this->tokenFor($superadmin, TokenAbility::ManageInstance)->onPage($selected, ['profile' => 'write']);
        $plain = $this->plainToken($token);

        $this->usingToken($plain);
        $this->putJson("/api/v1/pages/{$selected->slug}", ['title' => 'Changed'])->assertOk();
        $this->putJson("/api/v1/pages/{$selected->slug}", ['theme' => 'aviditas'])->assertForbidden();
        $this->getJson("/api/v1/pages/{$other->slug}")->assertForbidden();
        $this->getJson("/api/v1/pages/{$ownPage->slug}")->assertForbidden();
        $this->getJson('/api/v1/pages')->assertJsonPath('data.*.slug', [$selected->slug]);

        ApiToken::query()->sole()->update(['abilities' => []]);
        $this->usingToken($plain);
        $this->getJson("/api/v1/pages/{$selected->slug}")->assertForbidden();
        $this->getJson('/api/v1/pages')->assertJsonPath('data', []);
    }

    public function test_delete_tick_covers_only_the_pages_on_an_adjusted_token(): void
    {
        $owner = User::factory()->owner()->create();
        [$onToken, $offToken] = Page::factory()->count(2)->create(['owner_user_id' => $owner->id]);
        $this->usingToken($this->tokenFor($owner, TokenAbility::DeletePages)->onPage($onToken, ['links' => 'read']));

        $this->deleteJson("/api/v1/pages/{$offToken->slug}")->assertForbidden();
        $this->deleteJson("/api/v1/pages/{$onToken->slug}")->assertOk();

        $this->assertModelExists($offToken);
        $this->assertModelMissing($onToken);
    }

    public function test_token_receives_the_page_it_creates_with_image_uploads_but_without_the_media_library(): void
    {
        $owner = User::factory()->owner()->create();
        $plain = $this->plainToken($this->tokenFor($owner)->withoutPages());

        $this
            ->usingToken($plain)
            ->postJson('/api/v1/pages', ['slug' => 'created'])
            ->assertCreated()
            ->assertJsonPath('data.permissions.profile.write', true);
        $dashboardPage = Page::factory()->create(['owner_user_id' => $owner->id]);
        $created = Page::query()->where('slug', 'created')->sole();

        $this->usingToken($plain);
        $this->putJson('/api/v1/pages/created', ['title' => 'Changed', 'theme' => 'aviditas', 'support_links' => [], 'forward_utms' => true])->assertOk();
        $this->getJson('/api/v1/pages/created/analytics/overview')->assertOk();
        $this->getJson("/api/v1/pages/{$dashboardPage->slug}")->assertForbidden();
        $this->getJson('/api/v1/pages')->assertJsonPath('data.*.slug', ['created']);
        $this->getJson('/api/v1/account/media')->assertForbidden();
        $this->getJson('/api/v1/pages/created/media')->assertForbidden();
        $this->assertTrue($this->requestUser($plain)->can('placeImages', $created));
        $this->assertFalse($this->requestUser($plain)->can('writeMedia', $created));
        $this->assertFalse($this->requestUser($plain)->can('placeImages', $dashboardPage));

        $this->putJson('/api/v1/pages/created', ['slug' => 'renamed'])->assertOk();
    }

    public function test_mirrored_token_stores_no_page_when_it_creates_one(): void
    {
        $this->usingToken($this->tokenFor(User::factory()->owner()->create()))
            ->postJson('/api/v1/pages', ['slug' => 'created'])
            ->assertCreated();

        $this->assertDatabaseEmpty('api_token_page_access');
    }

    public function test_image_uploads_need_media_write_of_the_token_owner(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $employee = User::factory()->employee($owner)->create();
        $access = $this->grantAccess($employee, $page, ['profile' => 'write', 'media' => 'read']);
        $plain = $this->plainToken($this->tokenFor($employee)->onPage($page, ['can_upload_images' => true]));

        $this->assertFalse($this->requestUser($plain)->can('placeImages', $page));
        $access->update(['media' => 'write']);
        $this->assertTrue($this->requestUser($plain)->can('placeImages', $page));

        $withoutUploads = $this->plainToken($this->tokenFor($employee)->onPage($page, ['media' => 'read']));
        $this->assertFalse($this->requestUser($withoutUploads)->can('placeImages', $page));
    }

    public function test_media_library_needs_media_access_on_a_page_of_the_own_account(): void
    {
        $superadmin = $this->superadmin();
        $ownPage = Page::factory()->create(['owner_user_id' => $superadmin->id]);
        $foreignPage = Page::factory()->create(['owner_user_id' => User::factory()->owner()]);
        $this->media($superadmin);
        $deletion = fn (): TestResponse => $this->postJson('/api/v1/account/media/deletion-preview', [
            'ids' => [Media::query()->sole()->id],
        ]);

        $this->usingToken($this->tokenFor($superadmin, TokenAbility::ManageInstance)->onPage($foreignPage, ['media' => 'write']));
        $this->getJson('/api/v1/account/media')->assertForbidden();
        $deletion()->assertForbidden();

        $this->usingToken($this->tokenFor($superadmin)->onPage($ownPage, ['media' => 'read']));
        $this->getJson('/api/v1/account/media')->assertOk()->assertJsonPath('data.items.0.can_delete', false);
        $deletion()->assertForbidden();

        $this->usingToken($this->tokenFor($superadmin)->onPage($ownPage, ['media' => 'write']));
        $this->getJson('/api/v1/account/media')->assertOk()->assertJsonPath('data.items.0.can_delete', true);
        $deletion()->assertOk();
    }

    public function test_media_used_on_a_page_outside_the_token_cannot_be_deleted_and_hides_that_page(): void
    {
        $owner = User::factory()->owner()->create();
        $onToken = Page::factory()->create(['owner_user_id' => $owner->id]);
        $media = $this->media($owner);
        Page::factory()->create(['owner_user_id' => $owner->id, 'image_path' => $media->path]);

        $this->usingToken($this->tokenFor($owner)->onPage($onToken, ['media' => 'write']));
        $this
            ->getJson('/api/v1/account/media')
            ->assertOk()
            ->assertJsonPath('data.items.0.can_delete', false)
            ->assertJsonPath('data.items.0.usages', []);
        $this->postJson('/api/v1/account/media/deletion-preview', ['ids' => [$media->id]])->assertForbidden();
    }

    public function test_theme_usage_names_only_pages_the_token_reaches(): void
    {
        $owner = User::factory()->owner()->create();
        $owner->globalPermissions()->updateOrCreate([], ['theme_install' => true]);
        [$onToken] = Page::factory()->count(2)->create(['owner_user_id' => $owner->id, 'theme' => 'aviditas']);

        $this
            ->usingToken($this->tokenFor($owner)->onPage($onToken, ['design' => 'read']))
            ->getJson('/api/v1/themes/aviditas/usage')
            ->assertOk()
            ->assertJsonPath('data.pages.*.slug', [$onToken->slug])
            ->assertJsonPath('data.foreign_usage', true);

        $this
            ->usingToken($this->tokenFor($this->superadmin()))
            ->getJson('/api/v1/themes/aviditas/usage')
            ->assertOk()
            ->assertJsonPath('data.pages', [])
            ->assertJsonPath('data.foreign_usage', true);
    }

    public function test_assigned_legal_text_needs_manage_instance_for_deletion(): void
    {
        $superadmin = $this->superadmin();
        $legal = $this->legal();
        $page = Page::factory()->create(['owner_user_id' => $superadmin->id]);
        $page->legals()->attach($legal);
        $force = ['force' => true, 'affected_page_ids' => [$page->id]];

        $this->usingToken($this->tokenFor($superadmin));
        $this->deleteJson("/api/v1/legals/{$legal->id}", $force)->assertForbidden();
        $this->usingToken($this->tokenFor($superadmin, TokenAbility::ManageInstance));
        $this->deleteJson("/api/v1/legals/{$legal->id}", $force)->assertOk();
    }

    public function test_account_shown_to_a_restricted_token_keeps_its_real_rights(): void
    {
        $superadmin = $this->superadmin();
        $account = User::factory()->owner()->create();
        $account->globalPermissions()->updateOrCreate([], ['legal_edit' => true, 'theme_install' => true]);
        $this->usingToken($this->tokenFor($superadmin, TokenAbility::ManageInstance)->adjustedGlobally());

        $this
            ->getJson("/api/v1/accounts/{$account->id}")
            ->assertOk()
            ->assertJsonPath('data.global_legal_capabilities.edit', true)
            ->assertJsonPath('data.global_theme_capabilities.install', true);
        $this
            ->getJson("/api/v1/accounts/{$superadmin->id}")
            ->assertOk()
            ->assertJsonPath('data.global_legal_capabilities.delete', true);
        $this->getJson('/api/v1/me')->assertJsonPath('data.global_legal_capabilities.edit', false);
    }

    public function test_invitations_follow_the_employee_and_instance_ticks(): void
    {
        Notification::fake();
        $this->enableMailFeatures();
        $superadmin = $this->superadmin();
        $foreign = User::factory()->owner()->create();
        $invite = function (User $account): TestResponse {
            $page = Page::factory()->create(['owner_user_id' => $account->id]);

            return $this->postJson('/api/v1/invitations', [
                'email' => Str::random(8).'@example.com',
                'role' => 'employee',
                'account_owner_id' => $account->id,
                'locale' => 'en',
                'page_access' => [[
                    'page_id' => $page->id, 'profile' => 'read', 'design' => 'none', 'links' => 'none',
                    'support' => 'none', 'analytics' => 'none', 'can_change_slug' => false,
                ]],
            ]);
        };
        $inviteOwner = fn (): TestResponse => $this->postJson('/api/v1/invitations', [
            'email' => Str::random(8).'@example.com', 'role' => 'owner', 'locale' => 'en',
        ]);

        $this->usingToken($this->tokenFor($superadmin));
        $invite($superadmin)->assertForbidden();
        $this->getJson('/api/v1/invitations')->assertForbidden();

        $this->usingToken($this->tokenFor($superadmin, TokenAbility::ManageEmployees));
        $invite($superadmin)->assertCreated();
        $invite($foreign)->assertForbidden();
        $inviteOwner()->assertForbidden();

        $this->usingToken($this->tokenFor($superadmin, TokenAbility::ManageInstance));
        $invite($superadmin)->assertForbidden();
        $ownerInvitation = $inviteOwner()->assertCreated()->json('data.id');
        $this->getJson('/api/v1/invitations')->assertOk()->assertJsonCount(2, 'data');

        $this->usingToken($this->tokenFor($superadmin, TokenAbility::ManageEmployees));
        $this->getJson('/api/v1/invitations')->assertOk()->assertJsonCount(1, 'data');
        $this->deleteJson("/api/v1/invitations/{$ownerInvitation}")->assertForbidden();
    }

    /** @return list<TokenAbility> abilities that already contain this one */
    private static function impliedBy(TokenAbility $ability): array
    {
        return match ($ability) {
            TokenAbility::LegalCreate => [TokenAbility::LegalDelete],
            TokenAbility::LegalEdit => [TokenAbility::LegalCreate, TokenAbility::LegalDelete],
            default => [],
        };
    }

    /** @return list<TokenAbility> abilities this one has no effect without */
    private static function requiredBy(TokenAbility $ability): array
    {
        return $ability === TokenAbility::InstanceWideLegalsEdit ? [TokenAbility::LegalEdit] : [];
    }

    private function requestNeeding(TokenAbility $ability, User $accountOwner): TestResponse
    {
        $legal = ['type' => 'terms_of_service', 'name' => 'Terms', 'is_external' => true, 'external_url' => 'https://example.com'];

        return match ($ability) {
            TokenAbility::LegalCreate => $this->postJson('/api/v1/legals', $legal),
            TokenAbility::LegalEdit => $this->putJson('/api/v1/legals/'.$this->legal()->id, $legal),
            TokenAbility::LegalDelete => $this->deleteJson('/api/v1/legals/'.$this->legal()->id),
            TokenAbility::InfrastructureEdit => $this->getJson('/api/v1/legal-infrastructure'),
            TokenAbility::InstanceWideLegalsEdit => $this->putJson('/api/v1/instance-legals/imprint', ['legal_id' => null]),
            TokenAbility::ThemeInstall => $this->postJson('/api/v1/themes/install', []),
            TokenAbility::ThemeUninstall => $this->deleteJson('/api/v1/themes/not-installed'),
            TokenAbility::CreatePages => $this->postJson('/api/v1/pages', ['slug' => Str::lower(Str::random(12))]),
            TokenAbility::DeletePages => $this->deleteJson(
                '/api/v1/pages/'.Page::factory()->create(['owner_user_id' => $accountOwner->id])->slug,
            ),
            TokenAbility::ManageEmployees => $this->getJson('/api/v1/employees'),
            TokenAbility::ManageInstance => $this->getJson('/api/v1/audits'),
        };
    }

    /** @return array<string, mixed> the status of a request for every area of the page */
    private function reachableOn(Page $page): array
    {
        $base = "/api/v1/pages/{$page->slug}";

        return [
            'permissions' => $this->getJson($base)->json('data.permissions') ?? 'none',
            'view' => $this->getJson($base)->status(),
            'profile' => $this->putJson($base, ['title' => 'Changed'])->status(),
            'design' => $this->putJson($base, ['theme' => 'aviditas'])->status(),
            'support' => $this->putJson($base, ['support_links' => []])->status(),
            'links read' => $this->getJson($base.'/links')->status(),
            'links write' => $this->postJson($base.'/links', ['title' => 'New', 'url' => 'https://example.com'])->status(),
            'statistics' => $this->getJson($base.'/analytics/overview')->status(),
            'page media' => $this->getJson($base.'/media')->status(),
            'library' => $this->getJson('/api/v1/account/media')->status(),
            'unused media' => $this->postJson('/api/v1/account/media/unused-preview')->status(),
            'address' => $this->putJson($base, ['slug' => $page->slug])->status(),
            'legal texts' => $this->postJson($base.'/legals/sync', ['legal_ids' => []])->status(),
            'delete' => $this->deleteJson($base)->status(),
        ];
    }

    /** @return array<string, string|bool> */
    private function everything(): array
    {
        return [...array_fill_keys(PageAccess::AREAS, 'write'), 'can_change_slug' => true];
    }

    /** @param array<string, string|bool> $grant */
    private function grantAccess(User $employee, Page $page, array $grant): PageAccess
    {
        return PageAccess::query()->create([
            'user_id' => $employee->id,
            'page_id' => $page->id,
            ...array_fill_keys(PageAccess::AREAS, 'none'),
            'can_change_slug' => false,
            ...$grant,
        ]);
    }

    /** Setup creates the superadmin without a permission row, unlike the factory. */
    private function superadmin(): User
    {
        $superadmin = User::factory()->superadmin()->create();
        $superadmin->globalPermissions()->delete();

        return $superadmin;
    }

    private function legal(): Legal
    {
        return Legal::create(['name' => 'Terms', 'type' => 'terms_of_service', 'content_markdown' => 'Text']);
    }

    private function media(User $owner): Media
    {
        return Media::query()->create([
            'account_owner_id' => $owner->id,
            'mime_type' => 'image/webp',
            'display_name' => 'image.webp',
            'path' => 'image.webp',
            'disk' => 'local',
            'bytes' => 10,
        ]);
    }

    /** The user as a request with this token sees them. */
    private function requestUser(#[SensitiveParameter] string $plain): User
    {
        $token = ApiToken::findToken($plain);

        return User::query()->findOrFail($token->tokenable_id)->withAccessToken($token);
    }
}
