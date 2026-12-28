<?php

declare(strict_types=1);

namespace Tests\Feature\ApiTokens;

use App\Enums\TokenAbility;
use App\Http\Controllers\Api\V1\PasskeyController;
use App\Models\Page;
use App\Models\PageAccess;
use App\Models\Passkey;
use App\Models\User;
use App\Services\TwoFactorService;
use Closure;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Passkeys\Actions\StorePasskey;
use Laravel\Passkeys\Http\Requests\PasskeyRegistrationRequest;
use Laravel\Sanctum\Sanctum;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PragmaRX\Google2FA\Google2FA;
use ReflectionClass;
use SensitiveParameter;
use Tests\Concerns\IssuesApiTokens;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;

class TokenLifecycleTest extends TestCase
{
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
        foreach ([$this->pageA, $this->pageB] as $page) {
            PageAccess::query()->create(['user_id' => $this->employee->id, ...$this->grant($page)]);
        }
    }

    public function test_withdrawn_page_is_refused_while_the_token_keeps_the_others(): void
    {
        $token = $this->plainToken($this->tokenFor($this->employee)
            ->onPage($this->pageA, ['links' => 'write'])
            ->onPage($this->pageB, ['links' => 'write']));

        $this->saveEmployee(['page_access' => [$this->grant($this->pageA)]])->assertOk();

        $this->assertStatusWith($token, $this->pageA, 200);
        $this->assertStatusWith($token, $this->pageB, 403);
    }

    /** @return array<string, array{Closure(self, bool): void}> */
    public static function waysToChangeAccess(): array
    {
        return [
            'permission save' => [static function (self $test, bool $grantsA): void {
                $test->saveEmployee(['page_access' => [
                    $test->grant($test->pageB), ...($grantsA ? [$test->grant($test->pageA)] : []),
                ]])->assertOk();
            }],
            'single page access save' => [static function (self $test, bool $grantsA): void {
                $level = $grantsA ? 'write' : 'none';
                $test->asDashboard($test->superadmin())
                    ->putJson("/api/v1/accounts/{$test->employee->id}/pages/{$test->pageA->id}/access", [
                        ...array_fill_keys(PageAccess::AREAS, $level),
                        'analytics' => $grantsA ? 'read' : 'none',
                        'can_change_slug' => false,
                    ])->assertOk();
            }],
        ];
    }

    /** @param Closure(self, bool): void $save */
    #[DataProvider('waysToChangeAccess')]
    public function test_regained_page_returns_to_a_mirrored_token_only(Closure $save): void
    {
        $adjusted = $this->plainToken($this->tokenFor($this->employee)
            ->onPage($this->pageA, ['links' => 'write'])
            ->onPage($this->pageB, ['links' => 'write']));
        $mirrored = $this->plainToken($this->tokenFor($this->employee));

        $save($this, false);
        $this->assertStatusWith($adjusted, $this->pageA, 403);
        $this->assertStatusWith($mirrored, $this->pageA, 403);

        $save($this, true);
        $this->assertStatusWith($adjusted, $this->pageA, 403);
        $this->assertStatusWith($adjusted, $this->pageB, 200);
        $this->assertStatusWith($mirrored, $this->pageA, 200);
    }

    public function test_losing_the_last_right_refuses_the_token_until_the_employee_is_enabled_again(): void
    {
        $token = $this->plainToken($this->tokenFor($this->employee));

        $this->saveEmployee(['page_access' => []])->assertOk()->assertJsonPath('data.is_active', false);
        $this->assertStatusWith($token, $this->pageB, 401);

        $this->saveEmployee(['page_access' => [$this->grant($this->pageB)], 'is_active' => true])->assertOk();
        $this->assertStatusWith($token, $this->pageB, 200);
    }

    public function test_saving_an_employee_who_is_already_disabled_keeps_the_token(): void
    {
        $this->plainToken($this->tokenFor($this->employee));
        $this->employee->update(['is_active' => false]);

        $this->saveEmployee(['page_access' => [$this->grant($this->pageA)], 'is_active' => false])->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_permission_save_still_ends_sessions_and_raises_the_version(): void
    {
        $version = $this->employee->authentication_version;
        $this->app['db']->table('sessions')->insert([
            'id' => 'employee-session', 'user_id' => $this->employee->id, 'payload' => '', 'last_activity' => time(),
        ]);

        $this->saveEmployee(['page_access' => [$this->grant($this->pageA)]])->assertOk();

        $this->assertDatabaseMissing('sessions', ['id' => 'employee-session']);
        $this->assertSame($version + 1, $this->employee->fresh()?->authentication_version);
    }

    public function test_transferred_page_leaves_the_tokens_of_the_old_account(): void
    {
        $superadmin = $this->superadmin();
        $target = User::factory()->owner()->create();
        $ofOwner = $this->tokenFor($this->owner)->onPage($this->pageA, ['links' => 'read'])->create();
        $ofEmployee = $this->tokenFor($this->employee)
            ->onPage($this->pageA, ['links' => 'read'])
            ->onPage($this->pageB, ['links' => 'read'])
            ->create();
        $ofSuperadmin = $this->tokenFor($superadmin, TokenAbility::ManageInstance)
            ->onPage($this->pageA, ['links' => 'read'])
            ->create();
        $url = "/api/v1/page-assignments/{$this->pageA->id}";

        $this->asDashboard($superadmin);
        $confirmation = $this->postJson($url.'/preview', ['owner_user_id' => $target->id])->assertOk()->json('data.confirmation');
        $this->putJson($url, ['owner_user_id' => $target->id, 'confirmation' => $confirmation])->assertOk();

        $this->assertSame([], $ofOwner->pageAccesses()->pluck('page_id')->all());
        $this->assertSame([$this->pageB->id], $ofEmployee->pageAccesses()->pluck('page_id')->all());
        $this->assertSame([$this->pageA->id], $ofSuperadmin->pageAccesses()->pluck('page_id')->all());
        $this->assertDatabaseCount('personal_access_tokens', 3);
    }

    public function test_page_a_superadmin_gives_away_leaves_a_token_without_manage_instance(): void
    {
        $superadmin = $this->superadmin();
        $page = Page::factory()->create(['owner_user_id' => $superadmin->id]);
        $token = $this->tokenFor($superadmin)->onPage($page, ['links' => 'read'])->create();
        $url = "/api/v1/page-assignments/{$page->id}";

        $this->asDashboard($superadmin);
        $confirmation = $this->postJson($url.'/preview', ['owner_user_id' => $this->owner->id])->json('data.confirmation');
        $this->putJson($url, ['owner_user_id' => $this->owner->id, 'confirmation' => $confirmation])->assertOk();

        $this->assertSame(0, $token->pageAccesses()->count());
    }

    /** @return array<string, array{Closure(self): mixed, bool}> */
    public static function accountChanges(): array
    {
        $identity = static fn (array $data): Closure => static fn (self $test): TestResponse => $test
            ->asDashboard($test->employee)
            ->putJson('/api/v1/security/identity', [
                'name' => $test->employee->name, 'email' => $test->employee->email, ...$data,
            ])->assertOk();
        $account = static fn (array $data): Closure => static fn (self $test): TestResponse => $test
            ->asDashboard($test->superadmin())
            ->putJson("/api/v1/accounts/{$test->employee->id}", ['email' => $test->employee->email, ...$data])
            ->assertOk();
        $password = ['password' => 'new-password-123', 'password_confirmation' => 'new-password-123'];

        return [
            'own name' => [$identity(['name' => 'Changed']), true],
            'own email' => [$identity(['email' => 'changed@example.com']), false],
            'own password' => [static fn (self $test): TestResponse => $test
                ->asDashboard($test->employee)->putJson('/api/v1/security/password', $password)->assertOk(), false],
            'name set by a superadmin' => [$account(['name' => 'Changed']), true],
            'email set by a superadmin' => [$account(['email' => 'changed@example.com']), false],
            'password set by a superadmin' => [$account($password), false],
            'disabled by a superadmin' => [$account(['is_active' => false]), false],
            'disabled by the account owner' => [static fn (self $test): TestResponse => $test
                ->asDashboard($test->owner)
                ->putJson("/api/v1/employees/{$test->employee->id}", ['is_active' => false])->assertOk(), false],
            'disabled with a permission save' => [static fn (self $test): TestResponse => $test
                ->saveEmployee(['page_access' => [$test->grant($test->pageA)], 'is_active' => false])->assertOk(), false],
            'moved to another account' => [static fn (self $test): TestResponse => $test
                ->asDashboard($test->superadmin())
                ->putJson("/api/v1/accounts/{$test->employee->id}/membership", [
                    'owner_user_id' => User::factory()->owner()->create()->id,
                ])->assertOk(), false],
            'removed' => [static fn (self $test): TestResponse => $test
                ->asDashboard($test->owner)->deleteJson("/api/v1/employees/{$test->employee->id}")->assertOk(), false],
            'passkey renamed' => [static fn (self $test): TestResponse => $test
                ->asDashboard($test->employee)
                ->putJson('/api/v1/security/passkeys/'.$test->passkey()->id, ['name' => 'Phone'])->assertOk(), true],
            'passkey removed' => [static fn (self $test): TestResponse => $test
                ->asDashboard($test->employee)
                ->deleteJson('/api/v1/security/passkeys/'.$test->passkey()->id)->assertOk(), false],
            'passkey added' => [static fn (self $test) => $test->registerPasskey(), false],
            'passkeys cleared by a superadmin' => [static fn (self $test): TestResponse => $test
                ->asDashboard($test->superadmin())
                ->deleteJson("/api/v1/accounts/{$test->employee->id}/passkeys")->assertOk(), false],
            'two-factor setup started' => [static fn (self $test): TestResponse => $test
                ->asDashboard($test->employee)->postJson('/api/v1/security/totp')->assertOk(), false],
            'two-factor setup confirmed' => [static function (self $test): void {
                $secret = app(TwoFactorService::class)->beginEnrollment($test->employee)['secret'];
                $test->asDashboard($test->employee)->postJson('/api/v1/security/totp/confirm', [
                    'code' => app(Google2FA::class)->getCurrentOtp($secret),
                ])->assertOk();
            }, false],
            'recovery codes renewed' => [static function (self $test): void {
                $test->employee->forceFill(['two_factor_confirmed_at' => now()])->save();
                $test->asDashboard($test->employee)->postJson('/api/v1/security/totp/recovery-codes')->assertOk();
            }, false],
            'two-factor setup removed' => [static fn (self $test): TestResponse => $test
                ->asDashboard($test->employee)->deleteJson('/api/v1/security/totp')->assertOk(), false],
            'two-factor setup reset by a superadmin' => [static fn (self $test): TestResponse => $test
                ->asDashboard($test->superadmin())
                ->deleteJson("/api/v1/accounts/{$test->employee->id}/totp")->assertOk(), false],
        ];
    }

    /** @param Closure(self): mixed $change */
    #[DataProvider('accountChanges')]
    public function test_only_changes_to_sign_in_data_or_status_delete_the_token(Closure $change, bool $keepsToken): void
    {
        $this->plainToken($this->tokenFor($this->employee));

        $change($this);

        $this->assertDatabaseCount('personal_access_tokens', $keepsToken ? 1 : 0);
    }

    /** @return array<string, array{string, array<string, string>}> */
    public static function consoleResets(): array
    {
        return [
            'password' => ['superadmin:reset-password', [
                'New password (minimum 8 characters)' => 'new-password-123',
                'Confirm new password' => 'new-password-123',
            ]],
            'two-factor setup' => ['superadmin:reset-totp', []],
            'passkeys' => ['superadmin:clear-passkeys', []],
        ];
    }

    /** @param array<string, string> $answers */
    #[DataProvider('consoleResets')]
    public function test_console_resets_delete_the_token(string $command, array $answers): void
    {
        $superadmin = $this->superadmin();
        $this->plainToken($this->tokenFor($superadmin));
        $question = match ($command) {
            'superadmin:reset-password' => "Reset the password for {$superadmin->email}?",
            'superadmin:reset-totp' => "Clear TOTP and recovery codes for {$superadmin->email}?",
            'superadmin:clear-passkeys' => "Clear every passkey for {$superadmin->email}?",
        };

        $run = $this->artisan($command);
        foreach ($answers as $prompt => $answer) {
            $run->expectsQuestion($prompt, $answer);
        }
        $run->expectsConfirmation($question, 'yes')->assertSuccessful()->run();

        $this->assertDatabaseEmpty('personal_access_tokens');
    }

    /** An installation has only one. */
    private function superadmin(): User
    {
        return User::query()->where('role', 'superadmin')->first() ?? User::factory()->superadmin()->create();
    }

    private function asDashboard(User $user): static
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        Sanctum::actingAs($user->fresh());

        return $this->withHeader('Origin', 'http://localhost:8080');
    }

    /** @param array<string, mixed> $data */
    private function saveEmployee(array $data): TestResponse
    {
        return $this->asDashboard($this->owner)->putJson("/api/v1/employees/{$this->employee->id}/permissions", $data);
    }

    private function assertStatusWith(#[SensitiveParameter] string $token, Page $page, int $status): void
    {
        $this->flushHeaders();
        $this->usingToken($token)->getJson("/api/v1/pages/{$page->slug}/links")->assertStatus($status);
    }

    /** @return array<string, string|bool> */
    private function grant(Page $page): array
    {
        return [
            'page_id' => $page->id,
            ...array_fill_keys(PageAccess::AREAS, 'write'),
            'analytics' => 'read',
            'can_change_slug' => false,
        ];
    }

    private function passkey(): Passkey
    {
        $passkey = new Passkey;
        $passkey->forceFill([
            'user_id' => $this->employee->id,
            'name' => 'Laptop',
            'credential_id' => Str::random(20),
            'credential' => [],
        ])->save();

        return $passkey;
    }

    /** The browser part of a registration cannot run here, so the package's action is replaced. */
    private function registerPasskey(): void
    {
        $request = new class extends PasskeyRegistrationRequest
        {
            public function credential(): PublicKeyCredential
            {
                return new ReflectionClass(PublicKeyCredential::class)->newInstanceWithoutConstructor();
            }

            public function registrationOptions(): PublicKeyCredentialCreationOptions
            {
                return new ReflectionClass(PublicKeyCredentialCreationOptions::class)->newInstanceWithoutConstructor();
            }
        };
        $request->setLaravelSession($this->app['session']->driver('array'));
        $request->session()->put('passkey.registration_version', $this->employee->authentication_version);
        $request->setUserResolver(fn (): User => $this->employee);
        $store = Mockery::mock(StorePasskey::class);
        $store->shouldReceive('__invoke')->once()->andReturnUsing(fn (): Passkey => $this->passkey());

        $this->app->make(PasskeyController::class)->store($request, $store);
    }
}
