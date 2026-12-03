<?php

declare(strict_types=1);

namespace App\Services;

use App\Http\Resources\PageResource;
use App\Models\Page;
use App\Models\User;
use Illuminate\Http\Request;

final class PageResponseService
{
    public function resource(Page $page, User $user, bool $withLegals = false): PageResource
    {
        $relations = $withLegals ? ['legals'] : [];
        if ($user->can('readLinks', $page) || $user->can('readMedia', $page)) {
            $relations['links'] = fn ($query) => $query->orderBy('sort_order');
        }

        $page->refresh()->load($relations);

        return new PageResource($page);
    }

    /** @return array<string, mixed> */
    public function data(Page $page, User $user, Request $request, bool $withLegals = false): array
    {
        return $this->resource($page, $user, $withLegals)->resolve($request);
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    public function filterSnapshot(array $snapshot, Page $page, User $user, Request $request): array
    {
        $currentShape = $this->data($page, $user, $request, true);
        $snapshot = array_intersect_key($snapshot, $currentShape);
        $snapshot['permissions'] = $currentShape['permissions'];
        if (! $user->can('readDesign', $page) && isset($snapshot['theme_config'])) {
            $snapshot['theme_config'] = array_intersect_key($snapshot['theme_config'], ['background' => true]);
        }
        if (! $user->can('readLinks', $page) && isset($snapshot['links'])) {
            $snapshot['links'] = array_map(fn (array $link): array => array_intersect_key(
                $link,
                array_flip(['id', 'title', 'thumbnail_url']),
            ), $snapshot['links']);
        }

        return $snapshot;
    }
}
