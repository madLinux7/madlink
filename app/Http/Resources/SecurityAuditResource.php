<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

class SecurityAuditResource extends JsonResource
{
    #[Override]
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'event' => $this->event,
            'actor' => $this->whenLoaded('actor', fn () => $this->actor?->only(['id', 'name', 'email'])),
            'target' => $this->whenLoaded('target', fn () => $this->target?->only(['id', 'name', 'email'])),
            'metadata' => $request->user()?->apiToken() === null ? $this->metadata : $this->withoutSignInMethods(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed>|null */
    private function withoutSignInMethods(): ?array
    {
        $metadata = $this->metadata;
        unset($metadata['method']);
        if (isset($metadata['fields'])) {
            $metadata['fields'] = array_values(array_diff($metadata['fields'], ['password']));
        }

        return $metadata;
    }
}
