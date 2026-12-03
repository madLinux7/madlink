<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MediaResource extends JsonResource
{
    #[\Override]
    public function toArray(Request $request): array
    {
        $kinds = $this->usages->pluck('kind')->unique()->values();

        return [
            'id' => $this->id,
            'display_name' => $this->display_name,
            'mime_type' => $this->mime_type,
            'bytes' => $this->bytes,
            'width' => $this->width,
            'height' => $this->height,
            'category' => $kinds->count() > 1 ? 'multiple' : $kinds->first() ?? 'unused',
            'unused' => $this->usages->isEmpty() && ! $this->draft_reserved,
            'draft_reserved' => (bool) $this->draft_reserved,
            'usages' => $this->accessible_usages ?? [],
            'url' => route('api.media.file', [$request->route('page'), $this->id], false),
            'can_reuse' =>
                $request->input('kind') !== 'profile-image'
                    || $this->width !== null
                    && $this->width === $this->height
                    && $this->width >= (int) config('madlink.min_image_dimension'),
        ];
    }
}
