<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class PasskeyOptionsTest extends TestCase
{
    use RefreshDatabase;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    public function test_login_options_are_discoverable_and_require_user_verification(): void
    {
        $this
            ->dashboard()
            ->getJson('/api/v1/auth/passkeys/options')
            ->assertOk()
            ->assertJsonPath('options.allowCredentials', [])
            ->assertJsonPath('options.userVerification', 'required')
            ->assertJsonPath('data.options.userVerification', 'required');
    }

    public function test_passkey_origins_include_the_local_dashboard_servers(): void
    {
        $this->assertSame(
            [
                'http://localhost:8080',
                'http://localhost:5173',
                'http://localhost:5174',
            ],
            config('passkeys.allowed_origins'),
        );
    }

    public function test_registration_requires_a_discoverable_credential_and_user_verification(): void
    {
        $user = User::factory()->create();
        $this
            ->dashboard()
            ->actingAs($user)
            ->getJson('/api/v1/security/passkeys/options')
            ->assertOk()
            ->assertJsonPath('options.authenticatorSelection.residentKey', 'required')
            ->assertJsonPath('options.authenticatorSelection.userVerification', 'required');
    }

    public function test_non_stateful_passkey_requests_are_rejected_cleanly(): void
    {
        $this
            ->getJson('/api/v1/auth/passkeys/options')
            ->assertStatus(419)
            ->assertJsonPath('message', 'A stateful dashboard session is required.');
    }

    private function dashboard(): static
    {
        return $this->withHeader('Origin', 'http://localhost:8080');
    }
}
