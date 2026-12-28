<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

class EmployeeResource extends JsonResource
{
    #[Override]
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'account_version' => $this->authentication_version,
            'is_active' => $this->is_active,
            'page_access' => PageAccessResource::collection($this->whenLoaded('pageAccesses')),
        ];
    }
}
