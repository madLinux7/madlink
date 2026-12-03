<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

final class ThemeMarketplaceResource extends JsonResource
{
    #[\Override]
    public function toArray($request): array
    {
        return $this->resource;
    }
}
