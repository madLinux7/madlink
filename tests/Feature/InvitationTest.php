<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Page;
use App\Models\User;
use App\Notifications\InvitationNotification;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class InvitationTest extends TestCase
{
    use RefreshDatabase, \Tests\Concerns\EnablesMailFeatures;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->enableMailFeatures();
    }

    public function test_disabled_mail_blocks_create_resend_but_accept_revoke_and_direct_creation_survive(): void
    {
        [$owner, $id, $token, $payload] = $this->invite();
        DB::table('global_settings')->update(['value' => 'false']);
        $this->postJson('/api/v1/invitations', [...$payload, 'email' => 'another@example.com'])->assertConflict();
        $this->postJson('/api/v1/invitations/'.$id.'/resend')->assertConflict();
        $this->getJson('/api/v1/invitations')->assertOk();
        DB::table('global_settings')->update(['value' => 'true']);
        [$owner, $id] = $this->invite(email: 'revoke@example.com');
        DB::table('global_settings')->update(['value' => 'false']);
        $this->deleteJson('/api/v1/invitations/'.$id)->assertOk();
        $admin = User::factory()->superadmin()->create();
        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/accounts', [
            'role' => 'owner',
            'name' => 'Direct',
            'email' => 'direct@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertCreated();
        $this->guest()->postJson('/api/v1/invitations/inspect', ['token' => $token])->assertOk();
        $this->guest()->postJson('/api/v1/invitations/accept', $this->acceptance($token))->assertOk();
    }

    public function test_owner_invitation_reserves_a_place_without_creating_a_user(): void
    {
        Notification::fake();
        $owner = User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        Sanctum::actingAs($owner);
        $this
            ->postJson('/api/v1/invitations', [
                'email' => ' Invite@Example.com ',
                'role' => 'employee',
                'locale' => 'de',
                'account_owner_id' => $owner->id,
                'page_access' => [[
                    'page_id' => $page->id,
                    'profile' => 'read',
                    'design' => 'none',
                    'links' => 'none',
                    'support' => 'none',
                    'analytics' => 'none',
                    'media' => 'none',
                    'can_change_slug' => false,
                ]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.email', 'invite@example.com')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonMissingPath('data.token_hash');
        $this->assertSame(1, User::count());
        $this
            ->getJson('/api/v1/account/quota')
            ->assertOk()
            ->assertJsonPath('data.quotas.employees.usage', 1)
            ->assertJsonPath('data.employee_reservations_available', true);
    }

    public function test_direct_creation_normalizes_and_rejects_an_existing_address(): void
    {
        $admin = User::factory()->superadmin()->create();
        User::factory()->owner()->create(['email' => 'existing@example.com']);
        Sanctum::actingAs($admin);
        $this
            ->postJson('/api/v1/accounts', [
                'role' => 'owner',
                'name' => 'New',
                'email' => ' EXISTING@EXAMPLE.COM ',
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
        $this
            ->postJson('/api/v1/accounts', [
                'role' => 'owner',
                'name' => 'New',
                'email' => ' NEW@EXAMPLE.COM ',
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ])
            ->assertCreated()
            ->assertJsonPath('data.email', 'new@example.com');
    }

    private function invite(?User $owner = null, string $email = 'invite@example.com'): array
    {
        Notification::fake();
        $owner ??= User::factory()->owner()->create();
        $page = Page::factory()->create(['owner_user_id' => $owner->id]);
        Sanctum::actingAs($owner);
        $payload = [
            'email' => $email,
            'role' => 'employee',
            'locale' => 'en',
            'account_owner_id' => $owner->id,
            'page_access' => [[
                'page_id' => $page->id,
                'profile' => 'read',
                'design' => 'none',
                'links' => 'write',
                'support' => 'none',
                'analytics' => 'read',
                'media' => 'read',
                'can_change_slug' => false,
            ]],
        ];
        $id = $this->postJson('/api/v1/invitations', $payload)->assertCreated()->json('data.id');
        $token = Notification::sent(new AnonymousNotifiable, InvitationNotification::class)->last()->token;

        return [$owner, $id, $token, $payload];
    }

    private function guest(): static
    {
        auth('sanctum')->forgetUser();
        auth('web')->forgetUser();

        return $this
            ->withHeader('Origin', 'http://localhost:8080')
            ->withSession(['_token' => 'invitation-test'])
            ->withHeader('X-CSRF-TOKEN', 'invitation-test');
    }

    private function acceptance(#[\SensitiveParameter] string $token): array
    {
        return [
            'token' => $token,
            'name' => 'Invited',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ];
    }

    public function test_acceptance_converts_reservation_after_limit_reduction_and_is_single_use(): void
    {
        [$owner, $id, $token] = $this->invite();
        config(['madlink.quotas.employees' => 0]);
        $this->guest()->withSession([
            '_token' => 'invitation-test',
            'authentication_version' => 999,
            'login.id' => $owner->id,
        ]);
        $this
            ->postJson('/api/v1/invitations/accept', $this->acceptance($token))
            ->assertOk()
            ->assertJsonPath('data.user.role', 'employee')
            ->assertJsonPath('data.user.email', 'invite@example.com');
        $this->assertAuthenticated('web');
        $this->assertDatabaseMissing('invitations', ['id' => $id]);
        $this->assertDatabaseHas('security_audits', [
            'event' => 'invitation.accepted',
            'target_user_id' => auth('web')->id(),
        ]);
        $this->assertSame(1, session('authentication_version'));
        $this->assertNull(session('login.id'));
        $this->getJson('/api/v1/account/quota')->assertOk()->assertJsonPath('data.quotas.employees.usage', 1);
        $this->guest()->postJson('/api/v1/invitations/inspect', ['token' => $token])->assertUnprocessable();
        $owner->refresh();
        $this->actingAs($owner, 'web');
        Sanctum::actingAs($owner);
        $this
            ->withHeader('Origin', 'https://external.invalid')
            ->postJson('/api/v1/invitations/'.$id.'/resend')
            ->assertNotFound();
        $this->getJson('/api/v1/invitations')->assertOk()->assertJsonCount(0, 'data');
        $this->assertSame(2, User::count());
    }

    public function test_resend_replaces_link_and_exact_seven_day_expiry(): void
    {
        $this->freezeTime();
        [$owner, $id, $token] = $this->invite();
        $this->travel(1)->days();
        $this->postJson('/api/v1/invitations/'.$id.'/resend')->assertOk();
        $new = Notification::sent(new AnonymousNotifiable, InvitationNotification::class)->last()->token;
        $this->assertNotSame($token, $new);
        $this->guest()->postJson('/api/v1/invitations/inspect', ['token' => $token])->assertUnprocessable();
        $this->postJson('/api/v1/invitations/inspect', ['token' => $new])->assertOk();
        $this->travel(7)->days();
        $this->postJson('/api/v1/invitations/inspect', ['token' => $new])->assertUnprocessable();
        Sanctum::actingAs($owner);
        $this->getJson('/api/v1/account/quota')->assertOk()->assertJsonPath('data.quotas.employees.usage', 0);
    }

    public function test_revocation_releases_reservation_and_resend_requires_capacity(): void
    {
        [$owner, $id, $token] = $this->invite();
        $this
            ->deleteJson('/api/v1/invitations/'.$id)
            ->assertOk()
            ->assertJsonPath('data.status', 'revoked');
        config(['madlink.quotas.employees' => 0]);
        $this->postJson('/api/v1/invitations/'.$id.'/resend')->assertUnprocessable();
        $this->guest()->postJson('/api/v1/invitations/inspect', ['token' => $token])->assertUnprocessable();
    }

    public function test_registered_address_rejects_acceptance_and_releases_reservation(): void
    {
        [$owner, $id, $token] = $this->invite();
        User::factory()->owner()->create(['email' => 'invite@example.com']);
        $this
            ->guest()
            ->withSession(['_token' => 'invitation-test'])
            ->withHeader('X-CSRF-TOKEN', 'invitation-test')
            ->postJson('/api/v1/invitations/accept', $this->acceptance($token))
            ->assertUnprocessable();
        Sanctum::actingAs($owner);
        $this->getJson('/api/v1/account/quota')->assertOk()->assertJsonPath('data.quotas.employees.usage', 0);
        $this->assertSame(2, User::count());
    }

    public function test_roles_foreign_accounts_and_missing_rights_are_rejected(): void
    {
        [$owner, $id, $token, $payload] = $this->invite();
        $other = User::factory()->owner()->create();
        Sanctum::actingAs($other);
        $this->deleteJson('/api/v1/invitations/'.$id)->assertForbidden();
        $this->postJson('/api/v1/invitations/'.$id.'/resend')->assertForbidden();
        $this->getJson('/api/v1/invitations')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson('/api/v1/invitations', [...$payload, 'email' => 'other@example.com'])->assertForbidden();
        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/invitations', [
            'role' => 'owner',
            'email' => 'owner@example.com',
            'locale' => 'en',
        ])->assertForbidden();
        $this->postJson('/api/v1/invitations', [
            ...$payload,
            'email' => 'empty@example.com',
            'page_access' => [],
        ])->assertUnprocessable();
        Sanctum::actingAs(User::factory()->employee($owner)->create());
        $this->getJson('/api/v1/invitations')->assertForbidden();
        $this->postJson('/api/v1/invitations', $payload)->assertForbidden();
    }

    public function test_direct_employee_creation_counts_reservations_and_pending_emails_are_unique(): void
    {
        [$owner, $id, $token, $payload] = $this->invite();
        $this
            ->postJson('/api/v1/invitations', [...$payload, 'email' => ' INVITE@EXAMPLE.COM '])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'This email address already has a pending invitation.');
        config(['madlink.quotas.employees' => 1]);
        Sanctum::actingAs(User::factory()->superadmin()->create());
        $this->postJson('/api/v1/accounts', [
            'role' => 'employee',
            'account_owner_id' => $owner->id,
            'email' => 'direct@example.com',
            'name' => 'Direct',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertUnprocessable();
    }

    public function test_acceptance_requires_session_and_rejects_existing_identity_and_overrides(): void
    {
        [$owner, $id, $token] = $this->invite();
        $this
            ->guest()
            ->withHeader('Origin', 'https://external.invalid')
            ->postJson('/api/v1/invitations/accept', $this->acceptance($token))
            ->assertStatus(419);
        Sanctum::actingAs($owner);
        $this
            ->withHeader('Origin', 'http://localhost:8080')
            ->withSession(['_token' => 'invitation-test'])
            ->withHeader('X-CSRF-TOKEN', 'invitation-test')
            ->postJson('/api/v1/invitations/accept', $this->acceptance($token))
            ->assertConflict()
            ->assertJsonStructure(['data', 'message', 'errors']);
        $this
            ->guest()
            ->withSession(['_token' => 'invitation-test'])
            ->withHeader('X-CSRF-TOKEN', 'invitation-test')
            ->postJson('/api/v1/invitations/accept', [...$this->acceptance($token), 'role' => 'superadmin'])
            ->assertUnprocessable();
    }

    public function test_changed_page_and_unavailable_target_are_rechecked_at_acceptance(): void
    {
        [$owner, $id, $token, $payload] = $this->invite();
        $owner->update(['is_active' => false]);
        $this
            ->guest()
            ->withSession(['_token' => 'invitation-test'])
            ->withHeader('X-CSRF-TOKEN', 'invitation-test')
            ->postJson('/api/v1/invitations/accept', $this->acceptance($token))
            ->assertUnprocessable();
        $owner->update(['is_active' => true]);
        Page::findOrFail($payload['page_access'][0]['page_id'])->delete();
        $this->postJson('/api/v1/invitations/accept', $this->acceptance($token))->assertUnprocessable();
        $this->assertSame(1, User::count());
    }

    public function test_superadmin_owner_invitation_creates_only_an_owner_at_acceptance(): void
    {
        Notification::fake();
        $admin = User::factory()->superadmin()->create();
        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/invitations', [
            'email' => 'owner@example.com',
            'role' => 'owner',
            'locale' => 'de',
        ])->assertCreated();
        $token = Notification::sent(new AnonymousNotifiable, InvitationNotification::class)->last()->token;
        $this->assertSame(1, User::count());
        $this
            ->guest()
            ->withSession(['_token' => 'invitation-test'])
            ->withHeader('X-CSRF-TOKEN', 'invitation-test')
            ->postJson('/api/v1/invitations/accept', $this->acceptance($token))
            ->assertOk()
            ->assertJsonPath('data.user.role', 'owner');
        $this->assertSame(0, Page::count());
    }

    public function test_security_resume_preserves_confirmed_totp_and_exposes_recovery_codes_only_on_confirmation(): void
    {
        [$owner, $id, $token] = $this->invite();
        $this->guest()->postJson('/api/v1/invitations/accept', $this->acceptance($token))->assertOk();
        $this->withSession(['_token' => 'invitation-test'])->withHeader('X-CSRF-TOKEN', 'invitation-test');
        $enrollment = $this->postJson('/api/v1/security/totp')->assertOk()->json('data');
        $code = new Google2FA()->getCurrentOtp($enrollment['secret']);
        $this->withSession(['_token' => 'invitation-test'])->withHeader('X-CSRF-TOKEN', 'invitation-test');
        $codes = $this
            ->postJson('/api/v1/security/totp/confirm', ['code' => $code])
            ->assertOk()
            ->json('data.recovery_codes');
        $this->assertCount(8, $codes);
        $this->withSession(['_token' => 'invitation-test'])->withHeader('X-CSRF-TOKEN', 'invitation-test');
        $this
            ->getJson('/api/v1/security')
            ->assertOk()
            ->assertJsonPath('data.user.authentication_methods.totp', true)
            ->assertJsonMissingPath('data.user.two_factor_recovery_codes');
        $this
            ->withSession(['_token' => 'invitation-test'])
            ->withHeader('X-CSRF-TOKEN', 'invitation-test')
            ->postJson('/api/v1/security/totp')
            ->assertUnprocessable();
        $this->getJson('/api/v1/security')->assertOk()->assertJsonPath('data.user.authentication_methods.totp', true);
    }

    public function test_acceptance_requires_csrf_even_with_a_stateful_origin(): void
    {
        $this->enforceCsrfProtection();

        [$owner, $id, $token] = $this->invite();
        auth('sanctum')->forgetUser();
        auth('web')->forgetUser();
        $this
            ->withHeader('Origin', 'http://localhost:8080')
            ->postJson('/api/v1/invitations/accept', $this->acceptance($token))
            ->assertStatus(419);
        $this->assertSame(1, User::count());
    }

    public function test_identity_change_normalizes_email_and_rejects_collisions(): void
    {
        $owner = User::factory()->owner()->create(['email' => 'owner@example.com']);
        User::factory()->owner()->create(['email' => 'taken@example.com']);
        Sanctum::actingAs($owner);
        $this
            ->putJson('/api/v1/security/identity', ['name' => 'Owner', 'email' => ' TAKEN@EXAMPLE.COM '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
        $this
            ->putJson('/api/v1/security/identity', ['name' => 'Owner', 'email' => ' NEW@EXAMPLE.COM '])
            ->assertOk()
            ->assertJsonPath('data.email', 'new@example.com');
    }

    public function test_an_account_with_pending_invitations_cannot_be_deleted(): void
    {
        [$owner, $id, $token, $payload] = $this->invite();
        Page::findOrFail($payload['page_access'][0]['page_id'])->delete();
        Sanctum::actingAs(User::factory()->superadmin()->create());
        $this->deleteJson('/api/v1/accounts/'.$owner->id)->assertUnprocessable();
        $this->deleteJson('/api/v1/invitations/'.$id)->assertOk();
        $this->deleteJson('/api/v1/accounts/'.$owner->id)->assertOk();
    }
}
