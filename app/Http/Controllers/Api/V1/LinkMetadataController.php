<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\LinkMetadataRequest;
use App\Http\Resources\LinkMetadataResource;
use App\Http\Traits\ApiResponse;
use App\Models\Page;
use App\Services\LinkMetadataService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use RuntimeException;

final class LinkMetadataController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly LinkMetadataService $metadata,
    ) {}

    public function store(LinkMetadataRequest $request, Page $page): JsonResponse
    {
        try {
            return $this->success(new LinkMetadataResource(
                $this->metadata->resolve($page, $request->user(), $request->validated('url')),
            ));
        } catch (QueryException $exception) {
            throw $exception;
        } catch (RuntimeException $exception) {
            return $this->error($exception->getMessage(), 422, ['url' => [$exception->getMessage()]]);
        }
    }
}
