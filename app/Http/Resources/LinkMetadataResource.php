<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;
use Override;

final class LinkMetadataResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray($request): array
    {
        /** @var array{title: ?string, thumbnail: ?array{asset_key?: string, url: string}} $metadata */
        $metadata = $this->resource;

        return [
            'title' => $metadata['title'],
            'thumbnail' => $metadata['thumbnail'],
        ];
    }
}
