<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Page;
use App\Models\User;
use App\Services\LegalCompletenessService;
use App\Services\LegalService;
use App\Services\MediaDeliveryService;
use App\Theming\ThemeRegistry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

class PageResource extends JsonResource
{
    #[Override]
    public function toArray(Request $request): array
    {
        $registry = app(ThemeRegistry::class);
        $user = $request->user();
        $permissions = $user instanceof User ? self::permissionsFor($user, $this->resource) : null;
        $canReadProfile = $permissions['profile']['read'] ?? false;
        $canReadDesign = $permissions['design']['read'] ?? false;
        $canReadLinks = $permissions['links']['read'] ?? false;
        $canReadSupport = $permissions['support']['read'] ?? false;
        $canReadMedia = $permissions['media']['read'] ?? false;
        $themeFaulty = $canReadDesign && ! $registry->isValid($this->theme);

        return [
            'id' => $this->id,
            'owner_user_id' => $this->owner_user_id,
            'slug' => $this->slug,
            'public_url' => $this->resource->publicUrl(),
            'custom_domain' => $this->custom_domain,
            ...(
                $canReadProfile
                    ? [
                        'title' => $this->title,
                        'bio' => $this->bio,
                        'image_url' => $this->image_path
                            ? app(MediaDeliveryService::class)->privateUrl(
                                $this->image_path,
                                $this->resource,
                            )
                            : null,
                        'social_links' => $this->social_links,
                        'seo_title' => $this->seo_title,
                        'seo_description' => $this->seo_description,
                        'og_image_url' => $this->og_image_path
                            ? app(MediaDeliveryService::class)->privateUrl(
                                $this->og_image_path,
                                $this->resource,
                            )
                            : null,
                        'is_published' => $this->is_published,
                        'legal_warnings' => app(LegalCompletenessService::class)->forPage($this->resource, app(LegalService::class)->requestInfrastructureSnapshot($request)),
                    ] : []
            ),
            ...(
                $canReadDesign
                    ? [
                        'background_url' => $this->background_path
                            ? app(MediaDeliveryService::class)->privateUrl(
                                $this->background_path,
                                $this->resource,
                            )
                            : null,
                        'background_mime_type' => app(
                            MediaDeliveryService::class,
                        )->mimeType($this->background_path),
                        'theme' => $this->theme,
                        'theme_faulty' => $themeFaulty,
                        'theme_config' => $this->theme_config,
                        'custom_css' => $this->custom_css,
                    ] : []
            ),
            ...(
                $canReadMedia && ! $canReadProfile
                    ? [
                        'title' => $this->title,
                        'image_url' => $this->image_path
                            ? app(MediaDeliveryService::class)->privateUrl(
                                $this->image_path,
                                $this->resource,
                            )
                            : null,
                    ] : []
            ),
            ...(
                $canReadMedia && ! $canReadDesign
                    ? [
                        'background_url' => $this->background_path
                            ? app(MediaDeliveryService::class)->privateUrl(
                                $this->background_path,
                                $this->resource,
                            )
                            : null,
                        'background_mime_type' => app(
                            MediaDeliveryService::class,
                        )->mimeType($this->background_path),
                        'theme' => $this->theme,
                        'theme_config' => ['background' => $this->theme_config['background'] ?? 'gradient'],
                    ] : []
            ),
            ...(
                $canReadMedia && ! $canReadLinks
                    ? [
                        'links' => $this->whenLoaded('links', fn () => $this->links->map(fn ($link): array => [
                            'id' => $link->id,
                            'title' => $link->title,
                            'thumbnail_url' => $link->thumbnail_path
                                ? app(MediaDeliveryService::class)->privateUrl(
                                    $link->thumbnail_path,
                                    $this->resource,
                                )
                                : null,
                        ])),
                    ] : []
            ),
            ...($canReadSupport ? ['support_links' => $this->support_links] : []),
            ...(
                $canReadLinks
                    ? [
                        'forward_utms' => $this->forward_utms,
                        'links' => LinkResource::collection($this->whenLoaded('links')),
                    ] : []
            ),
            'revisions' => [
                'profile' => $this->profile_revision,
                'design' => $this->design_revision,
                'support' => $this->support_revision,
                'links' => $this->links_revision,
                'legal' => $this->legal_revision,
            ],
            'permissions' => $permissions,
            'legal_ids' => $this->whenLoaded('legals', fn () => $this->legals->pluck('id')->values()->all()),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function permissionsFor(User $user, Page $page): array
    {
        return [
            'profile' => [
                'read' => $user->can('readProfile', $page),
                'write' => $user->can('writeProfile', $page),
            ],
            'design' => [
                'read' => $user->can('readDesign', $page),
                'write' => $user->can('writeDesign', $page),
            ],
            'links' => [
                'read' => $user->can('readLinks', $page),
                'write' => $user->can('writeLinks', $page),
            ],
            'support' => [
                'read' => $user->can('readSupport', $page),
                'write' => $user->can('writeSupport', $page),
            ],
            'media' => [
                'read' => $user->can('readMedia', $page),
                'write' => $user->can('writeMedia', $page),
            ],
            'analytics' => [
                'read' => $user->can('readAnalytics', $page),
            ],
            'preview' => $user->can('preview', $page),
            'change_slug' => $user->can('changeSlug', $page),
            'delete' => $user->can('delete', $page),
        ];
    }
}
