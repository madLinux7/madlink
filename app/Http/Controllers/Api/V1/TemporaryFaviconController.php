<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\TemporaryFaviconRequest;
use App\Http\Traits\ApiResponse;
use App\Models\Page;
use App\Services\TemporaryAssetService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use RuntimeException;

final class TemporaryFaviconController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly TemporaryAssetService $assets,
    ) {}

    public function store(TemporaryFaviconRequest $request, Page $page): JsonResponse
    {
        try {
            return $this->success($this->assets->stageFavicon($page, $request->validated('url')));
        } catch (QueryException $exception) {
            throw $exception;
        } catch (RuntimeException $exception) {
            return $this->error($exception->getMessage(), 422, ['url' => [$exception->getMessage()]]);
        }
    }
}
