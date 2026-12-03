<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class UserSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_identity_mutation_does_not_require_the_current_password_and_rotates_authentication_state(): void
    {
        $user = User::factory()->create();
        $originalVersion = $user->authentication_version;
        $user->createToken('future-automation');
        DB::table('sessions')->insert([
            'id' => 'another-session',
            'user_id' => $user->id,
            'user_agent' => 'Test',
            'payload' => '',
            'last_activity' => now()->timestamp,
        ]);
        Sanctum::actingAs($user);

        $this->putJson('/api/v1/security/identity', [
            'name' => 'Changed Name',
            'email' => 'changed@example.com',
        ])->assertOk();

        $user->refresh();
        $this->assertSame($originalVersion + 1, $user->authentication_version);
        $this->assertSame('changed@example.com', $user->email);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseCount('sessions', 0);
        $this->assertDatabaseHas('security_audits', ['event' => 'identity.updated']);
    }
}
