<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\MediaCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AccountMediaResource extends JsonResource
{
    #[\Override]
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'display_name' => $this->display_name,
            'mime_type' => $this->mime_type,
            'bytes' => $this->bytes,
            'width' => $this->width,
            'height' => $this->height,
            'category' => MediaCategory::classify($this->usages->pluck('kind')),
            'unused' => $this->usages->isEmpty() && ! $this->draft_reserved,
            'draft_reserved' => (bool) $this->draft_reserved,
            'url' => route('api.account.media.file', $this->id, false),
            'can_delete' => (bool) $this->can_delete,
            'usages' => $this->accessible_usages,
        ];
    }
}
