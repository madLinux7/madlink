<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\QuotaExceededException;
use App\Http\Controllers\Controller;
use App\Http\Requests\TemporaryMediaRequest;
use App\Http\Requests\TemporaryRemoteMediaRequest;
use App\Http\Traits\ApiResponse;
use App\Models\Page;
use App\Models\TemporaryAsset;
use App\Services\TemporaryAssetService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class TemporaryMediaController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly TemporaryAssetService $assets,
    ) {}

    public function store(TemporaryMediaRequest $request, Page $page, string $kind): JsonResponse
    {
        if ($request->filled('source_key')) {
            return $this->success($this->assets->stageSource($page, $request->user(), $kind, $request->validated('source_key'), $request->validated('original_name')));
        }

        return $this->success($this->assets->stageMedia(
            $page,
            $request->user(),
            $kind,
            $request->file('file'),
            $request->validated('original_name'),
        ));
    }

    public function show(Page $page, TemporaryAsset $temporaryAsset): StreamedResponse
    {
        abort_unless(
            $temporaryAsset->page_id === $page->id
            && $temporaryAsset->user_id === request()->user()?->id
            && ! $temporaryAsset->is_public
            && request()->user()?->can('readMedia', $page),
            404,
        );

        return $this->assets->response($temporaryAsset);
    }

    public function storeRemote(TemporaryRemoteMediaRequest $request, Page $page, string $kind): JsonResponse
    {
        try {
            return $this->success($this->assets->stageRemoteMedia(
                $page,
                $request->user(),
                $kind,
                $request->validated('url'),
            ));
        } catch (QuotaExceededException|QueryException $exception) {
            throw $exception;
        } catch (RuntimeException $exception) {
            return $this->error($exception->getMessage(), 422, ['url' => [$exception->getMessage()]]);
        }
    }
}
