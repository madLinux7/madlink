<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\SecurityAudit;
use App\Models\User;
use Illuminate\Support\Arr;

class SecurityAuditService
{
    private const REDACTED_KEYS = [
        'password',
        'password_confirmation',
        'token',
        'secret',
        'code',
        'recovery_code',
        'credential',
        'ip',
        'ip_address',
    ];

    /**
     * @param array<string, mixed> $metadata
     */
    public function record(
        string $event,
        ?User $actor = null,
        ?User $target = null,
        array $metadata = [],
    ): SecurityAudit {
        return SecurityAudit::create([
            'actor_user_id' => $actor?->id,
            'target_user_id' => $target?->id,
            'event' => $event,
            'metadata' => $this->redact($metadata),
            'created_at' => now(),
        ]);
    }

    /**
     * @param array<string, mixed> $metadata
     * @return array<string, mixed>
     */
    private function redact(array $metadata): array
    {
        foreach (Arr::dot($metadata) as $key => $value) {
            $leaf = str($key)->afterLast('.')->lower()->toString();
            if (in_array($leaf, self::REDACTED_KEYS, true)) {
                Arr::forget($metadata, $key);
            }
        }

        return $metadata;
    }
}
