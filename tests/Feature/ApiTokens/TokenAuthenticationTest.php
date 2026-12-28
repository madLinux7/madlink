<?php

declare(strict_types=1);

namespace Tests\Feature\ApiTokens;

use App\Enums\TokenAbility;
use App\Http\Middleware\RefuseApiTokens;
use App\Models\Page;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CallsMcpTools;
use Tests\Concerns\IssuesApiTokens;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

final class TokenAuthenticationTest extends TestCase
{
    use CallsMcpTools;
    use IssuesApiTokens;
    use RefreshDatabase;

    private const array DASHBOARD = ['Origin' => 'http://localhost:8080'];

    public function test_a_token_wins_over_a_valid_dashboard_session(): void
    {
        config(['session.driver' => 'file', 'session.files' => $this->sessionDirectory()]);
        $this->enforceCsrfProtection();
        $user = User::factory()->owner()->create();
        $payload = [
            'current_password' => 'password',
            'password' => 'changed-password',
            'password_confirmation' => 'changed-password',
        ];
        $sessionCookie = (string) config('session.cookie');
        $csrf = $this->withHeaders(self::DASHBOARD)->get('/sanctum/csrf-cookie');
        $this->withCookies([
            'XSRF-TOKEN' => $csrf->getCookie('XSRF-TOKEN')->getValue(),
            $sessionCookie => $csrf->getCookie($sessionCookie)->getValue(),
        ])->withHeader('X-XSRF-TOKEN', $csrf->getCookie('XSRF-TOKEN', false)->getValue());
        $login = $this->withCredentials()
            ->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk();
        $this->withCookies([
            'XSRF-TOKEN' => $login->getCookie('XSRF-TOKEN')->getValue(),
            $sessionCookie => $login->getCookie($sessionCookie)->getValue(),
        ])->withHeader('X-XSRF-TOKEN', $login->getCookie('XSRF-TOKEN', false)->getValue());

        $this->forgetRequestState();
        $this->putJson('/api/v1/security/password', $payload, [
            'Authorization' => 'Bearer '.$this->plainToken($this->tokenFor($user)),
        ])
            ->assertForbidden()
            ->assertJsonPath('message', 'API tokens cannot use this function.')
            ->assertHeaderMissing('Set-Cookie');
        $this->assertTrue(Hash::check('password', $user->fresh()->password));

        $this->forgetRequestState();
        $this->putJson('/api/v1/security/password', $payload)->assertOk();
        $this->assertTrue(Hash::check('changed-password', $user->fresh()->password));
    }

    private function sessionDirectory(): string
    {
        $directory = storage_path('framework/testing/sessions-'.bin2hex(random_bytes(8)));
        File::ensureDirectoryExists($directory);
        $this->beforeApplicationDestroyed(static fn () => File::deleteDirectory($directory));

        return $directory;
    }

    /** Octane starts every request without the session and guards of the previous one. */
    private function forgetRequestState(): void
    {
        $this->app['auth']->forgetGuards();
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');
    }

    public function test_an_expired_token_is_refused_by_rest_and_mcp(): void
    {
        $owner = User::factory()->owner()->create();
        $expired = $this->plainToken($this->tokenFor($owner)->state(['expires_at' => now()->subMinute()]));
        $unlimited = $this->plainToken($this->tokenFor($owner));

        $this->usingToken($expired)->getJson('/api/v1/me')->assertUnauthorized();
        $this->mcp($expired, 'tools/list')->assertUnauthorized();
        $this->usingToken($unlimited)->getJson('/api/v1/me')->assertOk();
        $this->mcp($unlimited, 'tools/list')->assertOk();
    }

    /** @return iterable<string, array{string, string}> */
    public static function closedRoutes(): iterable
    {
        foreach ([
            ['POST', 'auth/logout'],
            ['GET', 'security'],
            ['PUT', 'security/identity'],
            ['PUT', 'security/password'],
            ['POST', 'security/totp'],
            ['POST', 'security/totp/confirm'],
            ['POST', 'security/totp/recovery-codes'],
            ['DELETE', 'security/totp'],
            ['GET', 'security/passkeys/options'],
            ['POST', 'security/passkeys'],
            ['PUT', 'security/passkeys/1'],
            ['DELETE', 'security/passkeys/1'],
            ['GET', 'api-tokens'],
            ['POST', 'api-tokens'],
            ['PUT', 'api-tokens/1'],
            ['DELETE', 'api-tokens/1'],
            ['POST', 'accounts'],
            ['DELETE', 'accounts/{account}/totp'],
            ['DELETE', 'accounts/{account}/passkeys'],
            ['POST', 'pages/{page}/media-reservations'],
            ['PATCH', 'pages/{page}/media-reservations/key'],
            ['DELETE', 'pages/{page}/media-reservations/key'],
            ['POST', 'pages/{page}/temporary-assets/favicon'],
            ['POST', 'pages/{page}/temporary-assets/background'],
            ['POST', 'pages/{page}/temporary-assets/profile-image/remote'],
            ['GET', 'pages/{page}/temporary-assets/key'],
            ['POST', 'pages/{page}/preview/render'],
            ['POST', 'legals/preview/privacy'],
            ['POST', 'legals/preview/imprint'],
            ['POST', 'legals/1/infrastructure-review'],
            ['POST', 'pages/{page}/links/scrape'],
            ['POST', 'pages/{page}/links/import'],
            ['POST', 'pages/{page}/setup-import'],
            ['GET', '/preview/{page}'],
        ] as [$method, $path]) {
            yield "{$method} {$path}" => [$method, str_starts_with($path, '/') ? $path : '/api/v1/'.$path];
        }
    }

    #[DataProvider('closedRoutes')]
    public function test_closed_routes_refuse_even_an_unrestricted_superadmin_token(string $method, string $path): void
    {
        $superadmin = User::factory()->superadmin()->create();
        $page = Page::factory()->create(['owner_user_id' => $superadmin->id]);
        $path = strtr($path, ['{page}' => $page->slug, '{account}' => User::factory()->owner()->create()->id]);

        $response = $this->usingToken($this->tokenFor(
            $superadmin,
            TokenAbility::DeletePages,
            TokenAbility::ManageEmployees,
            TokenAbility::ManageInstance,
        ))->json($method, $path)->assertForbidden();

        if (str_starts_with($path, '/api/')) {
            $response->assertJsonPath('message', 'API tokens cannot use this function.');
        }
    }

    public function test_every_authenticated_route_is_either_closed_or_deliberately_open(): void
    {
        $closed = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route): bool => \in_array('auth:sanctum', $route->gatherMiddleware(), true) && $route->uri() !== 'api/mcp')
            ->filter(fn ($route): bool => ! \in_array(RefuseApiTokens::class, $route->excludedMiddleware(), true));

        $this->assertCount(\count(iterator_to_array(self::closedRoutes())), $closed);
        foreach ($closed as $route) {
            $this->assertContains(RefuseApiTokens::class, $route->gatherMiddleware(), $route->uri());
        }
    }

    public function test_an_account_can_be_renamed_but_its_sign_in_data_stays_out_of_reach(): void
    {
        $superadmin = User::factory()->superadmin()->create();
        $account = User::factory()->owner()->create(['name' => 'Before']);
        $token = $this->plainToken($this->tokenFor($superadmin, TokenAbility::ManageInstance));

        $this->usingToken($token)->putJson("/api/v1/accounts/{$account->id}", ['name' => 'After'])->assertOk();

        foreach ([
            ['email' => 'new@example.com'],
            ['email' => null],
            ['password' => 'new-password', 'password_confirmation' => 'new-password'],
            ['password' => null],
        ] as $forbidden) {
            $this->usingToken($token)
                ->putJson("/api/v1/accounts/{$account->id}", ['name' => 'Not saved', ...$forbidden])
                ->assertForbidden()
                ->assertJsonPath('message', 'API tokens cannot change email addresses or passwords.');
        }

        $saved = $account->fresh();
        $this->assertSame('After', $saved->name);
        $this->assertSame($account->email, $saved->email);
        $this->assertTrue(Hash::check('password', $saved->password));
    }

    public function test_sanctums_default_ability_grants_none_of_the_ticks(): void
    {
        $token = User::factory()->superadmin()->create()->createToken('test')->accessToken;

        foreach (TokenAbility::cases() as $ability) {
            $this->assertSame(! $ability->needsTick(), $token->allows($ability), $ability->value);
        }
        $token->mirrors_global_permissions = false;
        foreach (TokenAbility::cases() as $ability) {
            $this->assertFalse($token->allows($ability), $ability->value);
        }
    }
}
