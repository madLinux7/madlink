<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\PageImageSlot;
use App\Exceptions\QuotaExceededException;
use App\Http\Controllers\Controller;
use App\Http\Requests\PageImageDestroyRequest;
use App\Http\Requests\PageImageStoreRequest;
use App\Http\Traits\ApiResponse;
use App\Models\Page;
use App\Services\PageImageService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class PageImageController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly PageImageService $images,
    ) {}

    public function store(PageImageStoreRequest $request, Page $page, PageImageSlot $slot): JsonResponse
    {
        $image = $request->source();
        try {
            return $this->respond($this->images->place(
                $request,
                $page,
                $slot,
                $image,
                $request->revisions(),
                $request->validated('link_id'),
            ));
        } catch (QuotaExceededException|QueryException|HttpExceptionInterface $exception) {
            throw $exception;
        } catch (RuntimeException $exception) {
            // Only the download of a web address fails for reasons the client can act on.
            throw_unless(\is_string($image), $exception);

            return $this->error($exception->getMessage(), 422, ['url' => [$exception->getMessage()]]);
        }
    }

    public function destroy(PageImageDestroyRequest $request, Page $page, PageImageSlot $slot): JsonResponse
    {
        return $this->respond($this->images->place(
            $request,
            $page,
            $slot,
            null,
            $request->revisions(),
            $request->validated('link_id'),
        ));
    }

    /** @param array{status: int, message: string, data?: array<string, mixed>, errors?: array<string, mixed>} $result */
    private function respond(array $result): JsonResponse
    {
        return response()->json([
            'data' => $result['data'] ?? null,
            'message' => $result['message'],
            'errors' => $result['errors'] ?? null,
        ], $result['status']);
    }
}
