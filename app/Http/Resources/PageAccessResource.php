<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PageAccessResource extends JsonResource
{
    #[\Override]
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'page_id' => $this->page_id,
            'profile' => $this->profile->value,
            'design' => $this->design->value,
            'links' => $this->links->value,
            'support' => $this->support->value,
            'analytics' => $this->analytics->value,
            'media' => $this->media->value,
            'can_change_slug' => $this->can_change_slug,
        ];
    }
}
