<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ApiTokenPageAccess;
use App\Models\PageAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

class ApiTokenResource extends JsonResource
{
    #[Override]
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'mirrors_global_permissions' => $this->mirrors_global_permissions,
            'abilities' => $this->abilities,
            'mirrors_page_access' => $this->mirrors_page_access,
            'page_access' => $this->pageAccesses->map(static fn (ApiTokenPageAccess $access): array => $access->only([
                'page_id', ...PageAccess::AREAS, 'can_change_slug', 'can_upload_images',
            ])),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'last_used_at' => $this->last_used_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
