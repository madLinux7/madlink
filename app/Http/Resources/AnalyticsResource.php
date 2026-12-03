<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AnalyticsResource extends JsonResource
{
    #[\Override]
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
