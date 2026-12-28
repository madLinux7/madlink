<?php

declare(strict_types=1);

namespace Tests\Feature\ApiTokens;

use App\Enums\TokenAbility;
use App\Models\Page;
use App\Models\SecurityAudit;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\IssuesApiTokens;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class TokenAuditLogTest extends TestCase
{
    use IssuesApiTokens;
    use RefreshDatabase;

    private const array HIDDEN = [
        'password.updated', 'totp.enrollment_started', 'totp.enabled', 'totp.disabled', 'totp.recovery_codes_regenerated',
        'passkey.registered', 'passkey.renamed', 'passkey.removed', 'account.totp_reset', 'account.passkeys_cleared',
        'console.superadmin_totp_reset', 'console.superadmin_password_reset', 'console.superadmin_passkeys_cleared',
    ];

    public function test_token_reads_the_log_without_anything_about_sign_in_methods(): void
    {
        $superadmin = User::factory()->superadmin()->create();
        foreach (self::HIDDEN as $event) {
            $this->audit($superadmin, $event);
        }
        $this->audit($superadmin, 'login.succeeded', ['method' => 'passkey']);
        $this->audit($superadmin, 'login.failed', ['reason' => 'inactive']);
        $this->audit($superadmin, 'account.updated', ['fields' => ['name', 'password']]);
        $this->audit($superadmin, 'account.deleted', ['target_user_id' => 'x']);
        $visible = ['login.succeeded', 'login.failed', 'account.updated', 'account.deleted'];

        $response = $this
            ->usingToken($this->tokenFor($superadmin, TokenAbility::ManageInstance))
            ->getJson('/api/v1/audits')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', \count($visible));
        $items = collect($response->json('data.items'))->pluck('metadata', 'event');
        $this->assertEqualsCanonicalizing($visible, $items->keys()->all());
        $this->assertSame([], $items['login.succeeded']);
        $this->assertSame(['reason' => 'inactive'], $items['login.failed']);
        $this->assertSame(['fields' => ['name']], $items['account.updated']);

        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        Sanctum::actingAs($superadmin);
        $all = collect($this->getJson('/api/v1/audits')->assertOk()->json('data.items'))->pluck('metadata', 'event');
        $this->assertCount(\count(self::HIDDEN) + \count($visible), $all);
        $this->assertSame(['method' => 'passkey'], $all['login.succeeded']);
        $this->assertSame(['fields' => ['name', 'password']], $all['account.updated']);
    }

    public function test_token_sees_no_sign_in_methods_in_account_data(): void
    {
        $superadmin = User::factory()->superadmin()->create();
        $this->usingToken($this->tokenFor($superadmin, TokenAbility::ManageInstance));
        $this->getJson('/api/v1/me')->assertOk()->assertJsonMissingPath('data.authentication_methods');
        $this->getJson('/api/v1/accounts')->assertOk()->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.authentication_methods');

        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        Sanctum::actingAs($superadmin);
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.authentication_methods.totp', false);
        $this->getJson('/api/v1/accounts')->assertOk()->assertJsonPath('data.0.authentication_methods.totp', false);
    }

    public function test_reading_a_page_with_a_token_keeps_the_page_the_dashboard_opens_next(): void
    {
        $owner = User::factory()->owner()->create();
        [$first, $second] = Page::factory()->count(2)->create(['owner_user_id' => $owner->id]);
        $owner->update(['last_visited_page_id' => $first->id]);

        $this->usingToken($this->tokenFor($owner))->getJson("/api/v1/pages/{$second->slug}")->assertOk();
        $this->assertSame($first->id, $owner->fresh()?->last_visited_page_id);

        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        Sanctum::actingAs($owner);
        $this->getJson("/api/v1/pages/{$second->slug}")->assertOk();
        $this->assertSame($second->id, $owner->fresh()?->last_visited_page_id);
    }

    /** @param array<string, mixed>|null $metadata */
    private function audit(User $user, string $event, ?array $metadata = null): void
    {
        SecurityAudit::query()->create([
            'actor_user_id' => $user->id, 'target_user_id' => $user->id, 'event' => $event, 'metadata' => $metadata,
        ]);
    }
}
