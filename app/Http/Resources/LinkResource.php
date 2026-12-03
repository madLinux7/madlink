<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class LinkResource extends JsonResource
{
    #[\Override]
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'url' => $this->url,
            'thumbnail_url' => $this->thumbnail_path
                ? app(\App\Services\MediaDeliveryService::class)->privateUrl(
                    $this->thumbnail_path,
                    $request->route('page') ?? $this->resource->page,
                )
                : null,
            'favicon_url' => $this->favicon_path
                ? Storage::disk('public')->url($this->favicon_path)
                : null,
            'favicon_position' => $this->favicon_position,
            'thumbnail_position' => $this->thumbnail_position,
            'thumbnail_type' => $this->thumbnail_type,
            'title_position' => $this->title_position,
            'hide_title' => $this->hide_title,
            'is_top' => $this->is_top,
            'custom_css' => $this->custom_css,
            'design_presets' => $this->design_presets,
            'sort_order' => $this->sort_order,
            'is_visible' => $this->is_visible,
            'schedule_start' => $this->schedule_start?->toIso8601String(),
            'schedule_end' => $this->schedule_end?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
