<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OwnershipPreviewResource extends JsonResource
{
    #[\Override]
    public function toArray(Request $request): array
    {
        return collect($this->resource)->only([
            'page',
            'source',
            'target',
            'grants',
            'media',
            'drafts',
            'growth',
            'quotas',
            'exceeded',
            'allowed',
            'confirmation',
        ])->all();
    }
}
