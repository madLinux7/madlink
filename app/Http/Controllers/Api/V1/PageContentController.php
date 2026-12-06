<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\QuotaExceededException;
use App\Http\Controllers\Controller;
use App\Http\Requests\PageContentSaveRequest;
use App\Models\Page;
use App\Services\PageContentSaveService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class PageContentController extends Controller
{
    public function __construct(
        private readonly PageContentSaveService $service,
    ) {}

    public function update(PageContentSaveRequest $request, Page $page): JsonResponse
    {
        $idempotencyKey = (string) $request->header('Idempotency-Key');

        if (! preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/i', $idempotencyKey)) {
            return response()->json([
                'data' => null,
                'message' => 'A valid ULID Idempotency-Key header is required.',
                'errors' => ['idempotency_key' => ['The Idempotency-Key header must be a ULID.']],
            ], 422);
        }

        try {
            $result = $this->service->save($page, $request->user(), $idempotencyKey, $request->validated(), $request);
        } catch (QuotaExceededException|QueryException|HttpExceptionInterface $exception) {
            // Both extend RuntimeException: a database failure is no validation error, and aborts keep their status.
            throw $exception;
        } catch (InvalidArgumentException|RuntimeException $exception) {
            return response()->json([
                'data' => null,
                'message' => $exception->getMessage(),
                'errors' => ['temporary_assets' => [$exception->getMessage()]],
            ], 422);
        }

        return response()->json([
            'data' => $result['data'] ?? null,
            'message' => $result['message'],
            'errors' => $result['errors'] ?? null,
        ], $result['status']);
    }
}
