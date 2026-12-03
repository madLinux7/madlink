<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Link;
use App\Models\Page;
use App\Models\PageAccess;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class AccountQuotaTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_inherits_live_defaults_and_employee_reads_the_same_quota(): void
    {
        $owner = User::factory()->owner()->create();
        $employee = User::factory()->employee($owner)->create();
        Sanctum::actingAs($employee);
        $this
            ->getJson('/api/v1/account/quota')
            ->assertOk()
            ->assertJsonPath('data.account_id', $owner->id)
            ->assertJsonPath('data.quotas.pages.mode', 'inherit')
            ->assertJsonPath('data.quotas.pages.limit', 3)
            ->assertJsonPath('data.quotas.pages.default_limit', 3)
            ->assertJsonPath('data.quotas.storage_bytes.default_limit', 524_288_000)
            ->assertJsonPath('data.quotas.employees.usage', 1)
            ->assertJsonPath('data.quotas.storage_bytes.usage', 0);
        config(['madlink.quotas.pages' => 7]);
        $this
            ->getJson('/api/v1/account/quota')
            ->assertOk()
            ->assertJsonPath('data.quotas.pages.limit', 7)
            ->assertJsonPath('data.quotas.pages.default_limit', 7);
    }

    public function test_only_superadmin_can_change_owner_limits_and_reset_inheritance(): void
    {
        $admin = User::factory()->superadmin()->create();
        $owner = User::factory()->owner()->create();
        $employee = User::factory()->employee($owner)->create();
        $url = "/api/v1/accounts/{$owner->id}/limits";
        Sanctum::actingAs($owner);
        $this->getJson($url)->assertForbidden();
        $this->putJson($url, ['limits' => ['pages' => ['mode' => 'custom', 'value' => 0]]])->assertForbidden();
        Sanctum::actingAs($employee);
        $this->getJson($url)->assertForbidden();
        Sanctum::actingAs($admin);
        $this
            ->putJson($url, [
                'limits' => ['pages' => ['mode' => 'custom', 'value' => 0], 'links' => ['mode' => 'unlimited']],
            ])
            ->assertOk()
            ->assertJsonPath('data.quotas.pages.limit', 0)
            ->assertJsonPath('data.quotas.pages.default_limit', 3)
            ->assertJsonPath('data.quotas.links.limit', null)
            ->assertJsonPath('data.quotas.links.default_limit', 100);
        config(['madlink.quotas.pages' => 8]);
        $this
            ->getJson($url)
            ->assertOk()
            ->assertJsonPath('data.quotas.pages.limit', 0)
            ->assertJsonPath('data.quotas.pages.default_limit', 8);
        $this
            ->putJson($url, ['limits' => ['pages' => ['mode' => 'inherit']]])
            ->assertOk()
            ->assertJsonPath('data.quotas.pages.limit', 8)
            ->assertJsonPath('data.quotas.pages.source', 'server');
        $this->getJson("/api/v1/accounts/{$employee->id}/limits")->assertForbidden();
        $this->putJson("/api/v1/accounts/{$employee->id}/limits", [
            'limits' => ['pages' => ['mode' => 'unlimited']],
        ])->assertForbidden();
        $this
            ->getJson("/api/v1/accounts/{$admin->id}/limits")
            ->assertOk()
            ->assertJsonPath('data.quotas.pages.source', 'superadmin');
        $this->putJson("/api/v1/accounts/{$admin->id}/limits", [
            'limits' => ['pages' => ['mode' => 'custom', 'value' => 0]],
        ])->assertForbidden();
        foreach ([
            ['mode' => 'custom'],
            ['mode' => 'custom', 'value' => -1],
            ['mode' => 'custom', 'value' => 1.5],
            ['mode' => 'invalid'],
            ['mode' => 'inherit', 'value' => 3],
        ] as $limit) {
            $this->putJson($url, ['limits' => ['pages' => $limit]])->assertUnprocessable();
        }
        $this->putJson($url, ['limits' => ['unknown' => ['mode' => 'unlimited']]])->assertUnprocessable();
    }

    public function test_page_growth_counts_faulty_unpublished_pages_and_preserves_existing_data(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->unpublished()->create(['owner_user_id' => $owner->id, 'theme' => 'missing-theme']);
        config(['madlink.quotas.pages' => 1]);
        Sanctum::actingAs($owner);
        $this->getJson('/api/v1/account/quota')->assertJsonPath('data.quotas.pages.usage', 1);
        $this
            ->postJson('/api/v1/pages', ['slug' => 'blocked-page'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.quota.quota', 'pages')
            ->assertJsonPath('errors.quota.requested_increase', 1);
        config(['madlink.quotas.pages' => 0]);
        $this->putJson("/api/v1/pages/{$page->slug}", ['title' => 'Preserved'])->assertOk();
        $this->getJson('/api/v1/pages')->assertJsonCount(1, 'data');
        $this->deleteJson("/api/v1/pages/{$page->slug}")->assertOk();
        $this->postJson('/api/v1/pages', ['slug' => 'still-blocked'])->assertUnprocessable();
        config(['madlink.quotas.pages' => 1]);
        $this->postJson('/api/v1/pages', ['slug' => 'allowed-page'])->assertCreated();
    }

    public function test_links_share_account_quota_including_hidden_scheduled_and_faulty_pages(): void
    {
        $owner = User::factory()->owner()->create();
        $employee = User::factory()->employee($owner)->create();
        $admin = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        $faulty = Page::factory()->unpublished()->create(['owner_user_id' => $owner->id, 'theme' => 'missing-theme']);
        Link::factory()->for($faulty)->create(['is_visible' => false, 'schedule_start' => now()->addDay()]);
        PageAccess::create(['user_id' => $employee->id, 'page_id' => $page->id, 'links' => 'write']);
        config(['madlink.quotas.links' => 2]);
        Http::fake();
        Sanctum::actingAs($employee);
        $link = $this->postJson("/api/v1/pages/{$page->slug}/links", [
            'title' => 'Last',
            'url' => 'https://example.com',
        ])->assertCreated()->json('data.id');
        $this->getJson('/api/v1/account/quota')->assertJsonPath('data.quotas.links.usage', 2);
        Sanctum::actingAs($admin);
        $this
            ->postJson("/api/v1/pages/{$page->slug}/links", ['title' => 'Blocked', 'url' => 'https://example.com'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.quota.usage', 2)
            ->assertJsonPath('errors.quota.limit', 2);
        Sanctum::actingAs($owner);
        config(['madlink.quotas.links' => 0]);
        $this->putJson("/api/v1/pages/{$page->slug}/links/{$link}", ['title' => 'Edited'])->assertOk();
        $this->deleteJson("/api/v1/pages/{$page->slug}/links/{$link}")->assertOk();
        $this->getJson('/api/v1/account/quota')->assertJsonPath('data.quotas.links.usage', 1);
    }

    public function test_imports_and_content_save_reject_growth_atomically_but_allow_replacement_and_replay(): void
    {
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id, 'title' => 'Original']);
        Link::factory()->for($page)->create();
        $other = Page::factory()->create(['owner_user_id' => $owner->id]);
        Link::factory()->for($other)->create();
        config(['madlink.quotas.links' => 1]);
        Http::fake();
        Sanctum::actingAs($owner);
        $items = [
            ['title' => 'One', 'url' => 'https://example.com/1'],
            ['title' => 'Two', 'url' => 'https://example.com/2'],
        ];
        $this->postJson("/api/v1/pages/{$page->slug}/links/import", [
            'links' => $items,
        ])->assertUnprocessable()->assertJsonPath('errors.quota.requested_increase', 2);
        $this
            ->postJson("/api/v1/pages/{$page->slug}/setup-import", [
                'import_name' => true,
                'profile' => ['name' => 'Rejected'],
                'import_links' => true,
                'links' => $items,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.quota.requested_increase', 1);
        $this
            ->getJson("/api/v1/pages/{$page->slug}")
            ->assertJsonPath('data.title', 'Original')
            ->assertJsonCount(1, 'data.links');
        $payload = [
            'revisions' => ['profile' => 0, 'links' => 0],
            'profile' => ['title' => 'Rejected'],
            'links' => ['items' => [[...$items[0], 'client_key' => 'one'], [...$items[1], 'client_key' => 'two']]],
        ];
        $this
            ->withHeader('Idempotency-Key', (string) Str::ulid())
            ->patchJson("/api/v1/pages/{$page->slug}/content", $payload)
            ->assertUnprocessable()
            ->assertJsonPath('errors.quota.quota', 'links');
        $this
            ->getJson("/api/v1/pages/{$page->slug}")
            ->assertJsonPath('data.title', 'Original')
            ->assertJsonCount(1, 'data.links');
        $payload['profile']['title'] = 'Replacement';
        $payload['links']['items'] = [[...$items[0], 'client_key' => 'one']];
        $key = (string) Str::ulid();
        $this
            ->withHeader('Idempotency-Key', $key)
            ->patchJson("/api/v1/pages/{$page->slug}/content", $payload)
            ->assertOk()
            ->assertJsonCount(1, 'data.links');
        $this
            ->withHeader('Idempotency-Key', $key)
            ->patchJson("/api/v1/pages/{$page->slug}/content", $payload)
            ->assertOk()
            ->assertJsonPath('data.revisions.links', 1);
        $this
            ->postJson("/api/v1/pages/{$page->slug}/setup-import", ['import_links' => true, 'links' => [$items[1]]])
            ->assertOk()
            ->assertJsonPath('data.revisions.links', 2);
        $linkId = $this->getJson("/api/v1/pages/{$page->slug}/links")->json('data.0.id');
        $this->postJson("/api/v1/pages/{$page->slug}/links/bulk", [
            'action' => 'disable',
            'link_ids' => [$linkId],
        ])->assertOk();
        $this->getJson('/api/v1/account/quota')->assertJsonPath('data.quotas.links.usage', 2);
    }

    public function test_employee_creation_counts_disabled_members_and_other_quotas_remain_usable(): void
    {
        $admin = User::factory()->superadmin()->create();
        $owner = User::factory()->owner()->create();
        $employee = User::factory()->employee($owner)->disabled()->withGlobalPermissions(['legal_edit' => true])->create();
        config(['madlink.quotas.employees' => 1]);
        Sanctum::actingAs($admin);
        $data = [
            'role' => 'employee',
            'account_owner_id' => $owner->id,
            'name' => 'New employee',
            'email' => 'new@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ];
        $this
            ->postJson('/api/v1/accounts', $data)
            ->assertUnprocessable()
            ->assertJsonPath('errors.quota.quota', 'employees');
        $this
            ->putJson("/api/v1/accounts/{$owner->id}/limits", [
                'limits' => ['employees' => ['mode' => 'custom', 'value' => 0]],
            ])
            ->assertOk()
            ->assertJsonPath('data.quotas.employees.usage', 1);
        $this->putJson("/api/v1/accounts/{$employee->id}", ['is_active' => true])->assertOk();
        $this->postJson('/api/v1/accounts', [...$data, 'account_owner_id' => $admin->id])->assertCreated();
        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/pages', ['slug' => 'independent-quota'])->assertCreated();
        $this->getJson('/api/v1/account/quota')->assertJsonPath('data.quotas.employees.usage', 1);
    }

    public function test_rejected_save_cleans_prepared_media_and_keeps_the_staged_asset_for_retry(): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        config(['madlink.quotas.links' => 0]);
        Sanctum::actingAs($owner);
        $asset = $this
            ->postJson("/api/v1/pages/{$page->slug}/temporary-assets/profile-image", [
                'file' => UploadedFile::fake()->image('profile.jpg', 400, 400),
            ])
            ->assertOk()
            ->json('data');
        $payload = [
            'revisions' => ['profile' => 0, 'links' => 0],
            'profile' => ['image_asset_key' => $asset['key']],
            'links' => ['items' => [['client_key' => 'new', 'title' => 'New', 'url' => 'https://example.com']]],
        ];
        $key = (string) Str::ulid();
        $this
            ->withHeader('Idempotency-Key', $key)
            ->patchJson("/api/v1/pages/{$page->slug}/content", $payload)
            ->assertUnprocessable()
            ->assertJsonPath('errors.quota.quota', 'links');
        $this->assertSame([], Storage::disk('local')->files());
        $this->get($asset['url'])->assertOk();
        $this
            ->getJson("/api/v1/pages/{$page->slug}")
            ->assertJsonPath('data.image_url', null)
            ->assertJsonPath('data.revisions.profile', 0);
        config(['madlink.quotas.links' => 1]);
        $this
            ->withHeader('Idempotency-Key', $key)
            ->patchJson("/api/v1/pages/{$page->slug}/content", $payload)
            ->assertOk();
        $this->assertCount(1, Storage::disk('local')->files());
    }

    public function test_initial_schema_defaults_to_inherited_owner_limits(): void
    {
        $admin = User::factory()->superadmin()->create();
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        Sanctum::actingAs($owner);
        $this->getJson("/api/v1/pages/{$page->slug}")->assertOk();
        Sanctum::actingAs($admin);
        $this
            ->getJson("/api/v1/accounts/{$owner->id}/limits")
            ->assertOk()
            ->assertJsonPath('data.quotas.pages.mode', 'inherit')
            ->assertJsonPath('data.quotas.pages.usage', 1);
    }

    public function test_unlimited_owner_quotas_allow_growth_and_storage_overrides_have_measured_usage(): void
    {
        $admin = User::factory()->superadmin()->create();
        $owner = User::factory()->owner()->create();
        config(['madlink.quotas.pages' => 0, 'madlink.quotas.links' => 0]);
        Sanctum::actingAs($admin);
        $this
            ->putJson("/api/v1/accounts/{$owner->id}/limits", [
                'limits' => [
                    'pages' => ['mode' => 'unlimited'],
                    'links' => ['mode' => 'unlimited'],
                    'storage_bytes' => ['mode' => 'custom', 'value' => 0],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.quotas.storage_bytes.limit', 0)
            ->assertJsonPath('data.quotas.storage_bytes.usage', 0)
            ->assertJsonPath('data.quotas.storage_bytes.remaining', 0);
        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/pages', ['slug' => 'unlimited-owner'])->assertCreated();
        Http::fake();
        $this->postJson('/api/v1/pages/unlimited-owner/links', [
            'title' => 'Allowed',
            'url' => 'https://example.com',
        ])->assertCreated();
        $this
            ->getJson('/api/v1/account/quota')
            ->assertOk()
            ->assertJsonPath('data.quotas.links.usage', 1)
            ->assertJsonPath('data.quotas.links.remaining', null);
    }
}
