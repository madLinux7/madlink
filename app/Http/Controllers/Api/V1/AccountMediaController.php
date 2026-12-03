<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\AccountMediaDeleteRequest;
use App\Http\Requests\AccountMediaIndexRequest;
use App\Http\Traits\ApiResponse;
use App\Models\Media;
use App\Services\AccountMediaService;
use App\Services\AccountQuotaService;
use App\Services\MediaDeletionService;
use App\Services\MediaDeliveryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class AccountMediaController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly AccountMediaService $media,
    ) {}

    public function index(AccountMediaIndexRequest $request): JsonResponse
    {
        return $this->success($this->media->listing(
            $request->user(),
            $request->validated('category', 'all'),
            (int) $request->validated('page', 1),
            $request->validated('search'),
        ));
    }

    public function summary(Request $request, AccountQuotaService $quotas): JsonResponse
    {
        return $this->success($this->media->summary($request->user(), $quotas));
    }

    public function deletionPreview(AccountMediaDeleteRequest $request, MediaDeletionService $deletions): JsonResponse
    {
        return $this->success($deletions->preview($request->user(), $request->user(), $request->validated('ids')));
    }

    public function deleteMedia(AccountMediaDeleteRequest $request, MediaDeletionService $deletions): JsonResponse
    {
        return $this->success($deletions->delete(
            $request->user(),
            $request->user(),
            $request->validated('ids'),
            $request->validated('confirmation'),
        ));
    }

    public function unusedPreview(Request $request, MediaDeletionService $deletions): JsonResponse
    {
        return $this->success($deletions->unusedPreview($request->user()));
    }

    public function show(Request $request, Media $media): JsonResponse
    {
        return $this->success($this->media->detail($request->user(), $media));
    }

    public function file(Request $request, Media $media, MediaDeliveryService $delivery): BinaryFileResponse
    {
        $this->media->assertMedia($request->user(), $media);

        return $delivery->response($media);
    }
}
