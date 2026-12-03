<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\LinkBulkAction;
use App\Enums\QuotaType;
use App\Http\Controllers\Controller;
use App\Http\Requests\LinkBulkActionRequest;
use App\Http\Requests\LinkReorderRequest;
use App\Http\Requests\LinkStoreRequest;
use App\Http\Requests\LinkUpdateRequest;
use App\Http\Requests\ThumbnailUploadRequest;
use App\Http\Resources\LinkResource;
use App\Http\Traits\ApiResponse;
use App\Models\Link;
use App\Models\Page;
use App\Models\User;
use App\Services\AccountQuotaService;
use App\Services\FaviconService;
use App\Services\ImageService;
use App\Services\LinkBulkActionService;
use App\Services\TemporaryAssetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

final class LinkController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly AccountQuotaService $quotas,
        private readonly ImageService $imageService,
        private readonly FaviconService $faviconService,
        private readonly LinkBulkActionService $linkBulkActionService,
    ) {}

    public function index(Request $request, Page $page): JsonResponse
    {
        Gate::authorize('readLinks', $page);

        $links = $page->links()->orderBy('sort_order')->get();

        return $this->success(LinkResource::collection($links));
    }

    public function store(LinkStoreRequest $request, Page $page): JsonResponse
    {
        $data = $request->validated();

        $link = $this->quotas->transaction($page->owner_user_id, function (User $owner) use ($page, $data): Link {
            $this->quotas->assertGrowth($owner, QuotaType::Links, 1);
            if (! isset($data['sort_order'])) {
                $data['sort_order'] = ($page->links()->max('sort_order') ?? 0) + 1;
            }
            $link = $page->links()->create($data);
            $page->increment('links_revision');

            return $link;
        });

        // Fetch favicon
        $faviconPath = $this->faviconService->fetchAndCache($link->url);
        if ($faviconPath) {
            $link->update(['favicon_path' => $faviconPath]);
        }

        return $this->created(new LinkResource($link->fresh()));
    }

    public function show(Request $request, Page $page, Link $link): JsonResponse
    {
        Gate::authorize('readLinks', $page);
        if ($link->page_id !== $page->id) {
            return $this->notFound('Link not found.');
        }

        return $this->success(new LinkResource($link));
    }

    public function update(LinkUpdateRequest $request, Page $page, Link $link): JsonResponse
    {
        if ($link->page_id !== $page->id) {
            return $this->notFound('Link not found.');
        }

        $link->update($request->validated());

        // Re-fetch favicon if URL changed
        if ($request->has('url')) {
            $faviconPath = $this->faviconService->fetchAndCache($link->url);
            if ($faviconPath) {
                $link->update(['favicon_path' => $faviconPath]);
            }
        }
        $page->increment('links_revision');

        return $this->success(new LinkResource($link->fresh()));
    }

    public function destroy(Request $request, Page $page, Link $link): JsonResponse
    {
        Gate::authorize('writeLinks', $page);
        if ($link->page_id !== $page->id) {
            return $this->notFound('Link not found.');
        }
        $link->delete();
        $page->increment('links_revision');

        return $this->success(null, 'Link deleted.');
    }

    public function reorder(LinkReorderRequest $request, Page $page): JsonResponse
    {
        $pageId = $page->id;

        foreach ($request->validated('links') as $item) {
            Link::query()
                ->where('id', $item['id'])
                ->where('page_id', $pageId)
                ->update(['sort_order' => $item['sort_order']]);
        }
        $page->increment('links_revision');

        $links = $page->links()->orderBy('sort_order')->get();

        return $this->success(LinkResource::collection($links));
    }

    public function bulk(LinkBulkActionRequest $request, Page $page): JsonResponse
    {
        $action = LinkBulkAction::from($request->string('action')->toString());
        $links = $this->linkBulkActionService->apply($page, $action, $request->validated('link_ids'));
        $page->increment('links_revision');

        return $this->success([
            'action' => $action->value,
            'links' => LinkResource::collection($links)->resolve($request),
        ]);
    }

    public function uploadThumbnail(ThumbnailUploadRequest $request, Page $page, Link $link): JsonResponse
    {
        if ($link->page_id !== $page->id) {
            return $this->notFound('Link not found.');
        }

        try {
            $path = $request->filled('source_key')
                ? app(TemporaryAssetService::class)->storeSource($page, $request->user(), 'link-thumbnail', $request->validated('source_key'), $link->id)
                : $this->imageService->storeThumbnail($request->file('thumbnail'), $link->id);
            $link->update(['thumbnail_path' => $path]);
            $page->increment('links_revision');

            return $this->thumbnailResponse($request, $page, $link->fresh());
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function deleteThumbnail(Request $request, Page $page, Link $link): JsonResponse
    {
        Gate::authorize('writeMedia', $page);
        if ($link->page_id !== $page->id) {
            return $this->notFound('Link not found.');
        }
        $link->update(['thumbnail_path' => null]);
        $page->increment('links_revision');

        return $this->thumbnailResponse($request, $page, $link->fresh());
    }

    private function thumbnailResponse(Request $request, Page $page, Link $link): JsonResponse
    {
        $data = new LinkResource($link)->resolve($request);
        if (Gate::denies('readLinks', $page)) {
            $data = array_intersect_key($data, array_flip(['id', 'title', 'thumbnail_url']));
        }

        return $this->success($data);
    }
}
