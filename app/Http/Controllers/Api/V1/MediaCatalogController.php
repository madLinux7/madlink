<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\MediaDeleteRequest;
use App\Http\Requests\MediaReservationRequest;
use App\Http\Requests\PageMediaIndexRequest;
use App\Http\Resources\MediaResource;
use App\Http\Traits\ApiResponse;
use App\Models\Media;
use App\Models\Page;
use App\Models\TemporaryAsset;
use App\Services\AccountMediaService;
use App\Services\MediaCatalogService;
use App\Services\MediaDeletionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class MediaCatalogController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly MediaCatalogService $catalog,
        private readonly MediaDeletionService $deletions,
    ) {}

    public function index(PageMediaIndexRequest $request, Page $page, AccountMediaService $library): JsonResponse
    {
        return $this->success($library->selectionListing(
            $request->user(),
            $page,
            $request->validated('kind'),
            (int) $request->validated('page', 1),
            $request->validated('search'),
        ));
    }

    public function show(Request $request, Page $page, Media $media, AccountMediaService $library): JsonResponse
    {
        Gate::authorize('readMedia', $page);
        abort_unless($media->account_owner_id === $page->owner_user_id && $media->pending_deletion_at === null, 404);
        $media
            ->load('usages')
            ->loadExists(['reservations as draft_reserved' => fn ($query) => $query->where('expires_at', '>', now())]);
        $library->decorate($request->user(), [$media], $page);

        return $this->success(new MediaResource($media));
    }

    public function store(MediaReservationRequest $request, Page $page): JsonResponse
    {
        $asset = $this->catalog->reserveLibrary(
            $page,
            $request->user(),
            Media::query()->findOrFail($request->validated('media_id')),
            $request->validated('kind'),
        );

        return $this->created($this->reservationData($page, $asset));
    }

    public function renew(Request $request, Page $page, TemporaryAsset $temporaryAsset): JsonResponse
    {
        Gate::authorize('writeMedia', $page);
        $this->authorizeReservation($request, $page, $temporaryAsset);

        return $this->success($this->reservationData($page, $this->catalog->renew($temporaryAsset)));
    }

    public function destroy(Request $request, Page $page, TemporaryAsset $temporaryAsset): JsonResponse
    {
        $this->authorizeReservation($request, $page, $temporaryAsset);
        abort_unless($this->catalog->release($temporaryAsset), 503);

        return $this->success(null);
    }

    public function deletionPreview(MediaDeleteRequest $request, Page $page): JsonResponse
    {
        return $this->success($this->deletions->preview($page, $request->user(), $request->validated('ids')));
    }

    public function deleteMedia(MediaDeleteRequest $request, Page $page): JsonResponse
    {
        return $this->success($this->deletions->delete(
            $page,
            $request->user(),
            $request->validated('ids'),
            $request->validated('confirmation'),
        ));
    }

    private function authorizeReservation(Request $request, Page $page, TemporaryAsset $asset): void
    {
        Gate::authorize('readMedia', $page);
        abort_unless(
            $asset->page_id === $page->id
            && $asset->user_id === $request->user()->id
            && $asset->account_owner_id === $page->owner_user_id,
            404,
        );
    }

    /** @return array{key: string, media_id: ?string, expires_at: string, mime_type: ?string, url: string} */
    private function reservationData(Page $page, TemporaryAsset $asset): array
    {
        return [
            'key' => $asset->key,
            'media_id' => $asset->media_id,
            'expires_at' => $asset->expires_at->toIso8601String(),
            'mime_type' => $asset->mime_type,
            'url' => route('api.page-temporary-assets.show', [$page, $asset->key], false),
        ];
    }
}
