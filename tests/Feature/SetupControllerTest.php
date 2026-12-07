<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Models\Page;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Override;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class SetupControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    public function test_status_returns_needs_setup_true_when_no_users(): void
    {
        $res = $this->getJson('/api/v1/setup/status');

        $res->assertOk()
            ->assertJsonPath('data.needs_setup', true);
    }

    public function test_status_returns_needs_setup_false_when_user_exists(): void
    {
        User::factory()->create();

        $res = $this->getJson('/api/v1/setup/status');

        $res->assertOk()
            ->assertJsonPath('data.needs_setup', false);
    }

    public function test_complete_creates_superadmin_and_page_without_returning_a_token(): void
    {
        $res = $this
            ->withHeader('Origin', 'http://localhost:8080')
            ->withSession([])
            ->postJson('/api/v1/setup/complete', [
                'name' => 'Alice',
                'email' => 'alice@example.com',
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ]);

        $res
            ->assertCreated()
            ->assertJsonStructure(['data' => ['user']])
            ->assertJsonMissingPath('data.token')
            ->assertJsonPath('data.user.role', 'superadmin');

        $this->assertDatabaseHas('users', [
            'email' => 'alice@example.com',
            'role' => 'superadmin',
        ]);
        $this->assertDatabaseHas('pages', ['slug' => 'alice', 'owner_user_id' => $res->json('data.user.id')]);
        $this->assertAuthenticated();
        $page = Page::query()->where('slug', 'alice')->firstOrFail();
        $this->assertSame('aviditas', $page->theme);
        $this->assertSame(
            collect($this->getJson('/api/v1/themes')->assertOk()->json('data'))
                ->firstWhere('slug', 'aviditas')['reset_config'],
            $page->theme_config,
        );
    }

    public function test_complete_returns_409_when_user_already_exists(): void
    {
        User::factory()->create();

        $res = $this
            ->withHeader('Origin', 'http://localhost:8080')
            ->withSession([])
            ->postJson('/api/v1/setup/complete', [
                'name' => 'Bob',
                'email' => 'bob@example.com',
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ]);

        $res->assertConflict();
    }

    public function test_complete_validates_required_fields(): void
    {
        $res = $this
            ->withHeader('Origin', 'http://localhost:8080')
            ->withSession([])
            ->postJson('/api/v1/setup/complete', []);

        $res->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'password']);
    }

    public function test_complete_validates_password_confirmation(): void
    {
        $res = $this
            ->withHeader('Origin', 'http://localhost:8080')
            ->withSession([])
            ->postJson('/api/v1/setup/complete', [
                'name' => 'Alice',
                'email' => 'alice@example.com',
                'password' => 'password123',
                'password_confirmation' => 'wrong',
            ]);

        $res->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);
    }

    public function test_complete_returns_409_when_a_concurrent_setup_wins(): void
    {
        // Simulates losing the race: another superadmin appears between the emptiness check and this insert.
        User::creating(function (): void {
            User::withoutEvents(fn () => User::factory()->create(['role' => AccountRole::Superadmin]));
        });

        $this
            ->withHeader('Origin', 'http://localhost:8080')
            ->withSession([])
            ->postJson('/api/v1/setup/complete', $this->payload())
            ->assertConflict();

        $this->assertDatabaseMissing('users', ['email' => 'alice@example.com']);
        $this->assertDatabaseCount('pages', 0);
        $this->assertGuest();
    }

    public function test_complete_returns_409_when_another_sqlite_connection_wins_the_setup(): void
    {
        $database = tempnam(sys_get_temp_dir(), 'madlink-setup-race-');
        $this->assertIsString($database);
        $originalConnection = DB::getDefaultConnection();
        $connection = array_replace(config('database.connections.sqlite'), [
            'url' => null, 'database' => $database, 'journal_mode' => 'WAL', 'busy_timeout' => 0,
        ]);
        config(['database.connections.setup' => $connection, 'database.connections.competing_setup' => $connection]);
        DB::setDefaultConnection('setup');

        try {
            $this->artisan('migrate', ['--force' => true, '--no-interaction' => true])->assertSuccessful();
            DB::connection('competing_setup')->getPdo();

            // A commit by another connection after this request's first read would fail its deferred write.
            User::creating(function (): void {
                User::withoutEvents(fn () => User::factory()->superadmin()->connection('competing_setup')->create([
                    'email' => 'winner@example.com',
                ]));
            });

            $this
                ->withHeader('Origin', 'http://localhost:8080')
                ->withSession([])
                ->postJson('/api/v1/setup/complete', $this->payload())
                ->assertConflict();

            $this->assertSame(['winner@example.com'], DB::table('users')->pluck('email')->all());
            $this->assertDatabaseCount('pages', 0);
            $this->assertGuest();
        } finally {
            DB::setDefaultConnection($originalConnection);
            DB::purge('competing_setup');
            DB::purge('setup');
            unlink($database);
        }
    }

    public function test_complete_requires_a_stateful_session(): void
    {
        $this
            ->withHeader('Origin', 'https://external.invalid')
            ->postJson('/api/v1/setup/complete', $this->payload())
            ->assertStatus(419);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_complete_requires_csrf_even_with_a_stateful_origin(): void
    {
        $this->withMiddleware(ValidateCsrfToken::class);
        $this->enforceCsrfProtection();

        $this
            ->withHeader('Origin', 'http://localhost:8080')
            ->postJson('/api/v1/setup/complete', $this->payload())
            ->assertStatus(419);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_complete_is_rate_limited(): void
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this
                ->withHeader('Origin', 'http://localhost:8080')
                ->withSession([])
                ->postJson('/api/v1/setup/complete', [])
                ->assertUnprocessable();
        }

        $this
            ->withHeader('Origin', 'http://localhost:8080')
            ->withSession([])
            ->postJson('/api/v1/setup/complete', $this->payload())
            ->assertTooManyRequests();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_complete_starts_a_session_usable_for_security_enrollment(): void
    {
        $this
            ->withHeader('Origin', 'http://localhost:8080')
            ->withSession(['stale' => 'value'])
            ->postJson('/api/v1/setup/complete', $this->payload())
            ->assertCreated()
            ->assertSessionMissing('stale')
            ->assertSessionHas('authentication.last_activity_at');

        $this
            ->withHeader('Origin', 'http://localhost:8080')
            ->getJson('/api/v1/security')
            ->assertOk();
    }

    /**
     * @return array{name: string, email: string, password: string, password_confirmation: string}
     */
    private function payload(): array
    {
        return [
            'name' => 'Alice',
            'email' => 'alice@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ];
    }
}
