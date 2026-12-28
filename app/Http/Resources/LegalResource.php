<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Legal;
use App\Services\LegalCompletenessService;
use App\Services\LegalService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;
use Override;

class LegalResource extends JsonResource
{
    #[Override]
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $service = app(LegalService::class);
        $infrastructure = $service->requestInfrastructureSnapshot($request);

        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'canonical_path' => $this->type->canonicalPath(),
            'name' => $this->name,
            'is_external' => $this->is_external,
            'is_active' => $this->is_active,
            'instance_wide' => $this->instance_wide,

            // Imprint structured fields (used by imprint-type rows).
            'company' => $this->company,
            'contact_persons' => $this->contact_persons,
            'address' => $this->address,
            'email' => $this->email,
            'phone' => $this->phone,
            'vat_id' => $this->vat_id,
            ...$this->resource->only(Legal::IMPRINT_DETAIL_FIELDS),
            'completeness' => app(LegalCompletenessService::class)->forLegal($this->resource, $infrastructure),
            'additional_info' => $this->additional_info,
            'dispute_resolution_participating' => $this->dispute_resolution_participating,
            'dispute_resolution_name' => $this->dispute_resolution_name,
            'dispute_resolution_address' => $this->dispute_resolution_address,
            'dispute_resolution_url' => $this->dispute_resolution_url,

            // External URL + template/markdown content (non-imprint types).
            'infrastructure_review' => $service->infrastructureReview($this->resource, $infrastructure),
            'external_url' => $this->external_url,
            'privacy_config' => $this->privacy_config,
            'content_markdown' => $this->content_markdown,
            'content_html' => $service->resolvedContent($this->resource, $request->getPreferredLanguage(['en', 'de']) ?? 'en', null, $infrastructure),
            'permissions' => [
                'update' => $user !== null && Gate::forUser($user)->allows('update', $this->resource),
                'delete' => $user !== null && ! $this->instance_wide && Gate::forUser($user)->allows('delete', $this->resource),
            ],
            'assigned_pages' => $this->whenLoaded('pages', fn () => $this->pages
                ->only($this->visiblePageIds($request))
                ->map(static fn ($page): array => $page->only(['id', 'slug', 'title']))
                ->values()),
            'other_assigned_pages_count' => $this->whenLoaded('pages', fn (): int => $this->pages
                ->except($this->visiblePageIds($request))
                ->count()),

            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    /** @return list<string> read once per request, because a list holds many texts */
    private function visiblePageIds(Request $request): array
    {
        if (! $request->attributes->has(self::class)) {
            $request->attributes->set(self::class, $request->user()?->visiblePages()->pluck('id')->all() ?? []);
        }

        return $request->attributes->get(self::class);
    }
}
