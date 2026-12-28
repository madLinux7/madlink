<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\PageImageSlot;
use App\Exceptions\QuotaExceededException;
use App\Http\Controllers\Controller;
use App\Http\Requests\PageImageRequest;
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
            return $this->result($this->images->place(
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
            // The same exception type also stands for a full disk, which only the log can show.
            report($exception);

            return $this->error($exception->getMessage(), 422, ['url' => [$exception->getMessage()]]);
        }
    }

    public function destroy(PageImageRequest $request, Page $page, PageImageSlot $slot): JsonResponse
    {
        return $this->result($this->images->place(
            $request,
            $page,
            $slot,
            null,
            $request->revisions(),
            $request->validated('link_id'),
        ));
    }
}
