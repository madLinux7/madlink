<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Page;
use App\Models\User;
use App\Services\LegalInfrastructureState;
use App\Services\Scraper\HeadlessFetcher;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

class UserResource extends JsonResource
{
    #[Override]
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'locale' => $this->locale,
            'oauth_provider' => $this->oauth_provider,
            'last_visited_page_id' => $this->last_visited_page_id,
            'role' => $this->role->value,
            'account_owner_id' => $this->account_owner_id,
            'permissions' => ['create_page' => $this->can('create', Page::class)],
            'is_active' => $this->is_active,
            'global_legal_capabilities' => $this->effectiveGlobalLegalCapabilities(),
            'global_infrastructure_capabilities' => $this->effectiveGlobalInfrastructureCapabilities(),
            'global_instance_wide_legals_capabilities' => $this->effectiveGlobalInstanceWideLegalsCapabilities(),
            'global_theme_capabilities' => $this->effectiveGlobalThemeCapabilities(),
            'authentication_methods' => $this->when($request->user()?->apiToken() === null, fn (): array => [
                'password' => $this->password !== null,
                'totp' => $this->two_factor_confirmed_at !== null,
                'passkeys' => $this->passkeys()->exists(),
            ]),
            'navigation' => [
                'pages' => $this->isAccountOwner() || $this->visiblePages()->exists(),
                'legal' => collect($this->effectiveGlobalLegalCapabilities())->contains(true),
                'infrastructure' => app(LegalInfrastructureState::class)->forRequest($request)->enabled && collect($this->effectiveGlobalInfrastructureCapabilities())->contains(true),
                'account_management' => $this->administersInstance(),
                'sharing' => $this->can('manageEmployees', User::class),
            ],
            'link_import_available' => app(HeadlessFetcher::class)->isAvailable(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
