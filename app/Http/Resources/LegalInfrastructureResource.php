<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LegalInfrastructureResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'enabled' => $this->enabled,
            'revision' => $this->revision,
            'categories' => $this->categories,
            'updated_at' => $this->updated_at?->toIso8601String(),
            'capabilities' => $request->user()?->effectiveGlobalInfrastructureCapabilities(),
        ];
    }
}
