<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Models\SecurityAudit;
use App\Models\User;
use App\Services\SecurityAuditService;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class AuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_audits_have_no_ip_columns_and_redact_sensitive_metadata(): void
    {
        $user = User::factory()->create();

        app(SecurityAuditService::class)->record('security.changed', $user, $user, [
            'safe' => 'visible',
            'password' => 'never-store-me',
            'nested' => [
                'recovery_code' => 'never-store-me-either',
                'field' => 'visible',
            ],
        ]);

        $audit = SecurityAudit::query()->sole();

        $this->assertFalse(Schema::hasColumn('security_audits', 'ip_address'));
        $this->assertFalse(Schema::hasColumn('security_audits', 'ip'));
        $this->assertSame('visible', $audit->metadata['safe']);
        $this->assertArrayNotHasKey('password', $audit->metadata);
        $this->assertArrayNotHasKey('recovery_code', $audit->metadata['nested']);
        $this->assertSame('visible', $audit->metadata['nested']['field']);
    }

    public function test_only_superadmin_can_view_audits(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/audits')->assertForbidden();

        $superadmin = User::factory()->superadmin()->create();
        Sanctum::actingAs($superadmin);
        $this
            ->getJson('/api/v1/audits')
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['items', 'pagination'],
                'message',
                'errors',
            ]);
    }

    public function test_prune_command_respects_the_configured_retention_period(): void
    {
        config(['madlink.audit_retention_days' => 400]);

        SecurityAudit::create([
            'event' => 'expired',
            'created_at' => now()->subDays(401),
        ]);
        SecurityAudit::create([
            'event' => 'retained',
            'created_at' => now()->subDays(399),
        ]);

        $this
            ->artisan('audit:prune')
            ->expectsOutput('Pruned 1 security audit entries.')
            ->assertSuccessful();

        $this->assertDatabaseMissing('security_audits', ['event' => 'expired']);
        $this->assertDatabaseHas('security_audits', ['event' => 'retained']);
    }

    public function test_prune_command_keeps_everything_when_retention_is_null(): void
    {
        config(['madlink.audit_retention_days' => null]);
        SecurityAudit::create(['event' => 'old', 'created_at' => now()->subDays(4000)]);

        $this
            ->artisan('audit:prune')
            ->expectsOutput('Audit pruning disabled (audit_retention_days is null).')
            ->assertSuccessful();

        $this->assertDatabaseHas('security_audits', ['event' => 'old']);
    }
}
