<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

class AccountResource extends JsonResource
{
    #[Override]
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role->value,
            'account_owner_id' => $this->account_owner_id,
            'account_version' => $this->authentication_version,
            'is_active' => $this->is_active,
            'global_legal_capabilities' => $this->effectiveGlobalLegalCapabilities(),
            'global_infrastructure_capabilities' => $this->effectiveGlobalInfrastructureCapabilities(),
            'global_instance_wide_legals_capabilities' => $this->effectiveGlobalInstanceWideLegalsCapabilities(),
            'global_theme_capabilities' => $this->effectiveGlobalThemeCapabilities(),
            'authentication_methods' => $this->when($request->user()?->apiToken() === null, fn (): array => [
                'totp' => $this->two_factor_confirmed_at !== null,
                'passkeys' => $this->whenCounted('passkeys'),
            ]),
            'page_access' => PageAccessResource::collection($this->whenLoaded('pageAccesses')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
