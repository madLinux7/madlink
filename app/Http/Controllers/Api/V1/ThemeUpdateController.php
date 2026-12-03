<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\ApiErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\ThemeUpdateRequest;
use App\Http\Resources\ThemeUpdateResource;
use App\Http\Traits\ApiResponse;
use App\Services\ThemeUpdateService;
use Illuminate\Http\JsonResponse;

final class ThemeUpdateController extends Controller
{
    use ApiResponse;

    public function index(ThemeUpdateRequest $request, ThemeUpdateService $updates): JsonResponse
    {
        return $this->success(new ThemeUpdateResource($updates->status()));
    }

    public function search(ThemeUpdateRequest $request, ThemeUpdateService $updates): JsonResponse
    {
        return $this->execute(fn (): array => $updates->search(actor: $request->user()));
    }

    public function apply(ThemeUpdateRequest $request, ThemeUpdateService $updates, ?string $slug = null): JsonResponse
    {
        $data = $request->validated();

        return $this->execute(fn (): array => $updates->apply($slug !== null ? [[...$data, 'slug' => $slug]] : $data['targets'], $request->user(), $slug !== null && ($data['overwrite_local_changes'] ?? false)), $slug !== null);
    }

    private function execute(\Closure $operation, bool $single = false): JsonResponse
    {
        try {
            $result = $operation();
            if ($single && array_any($result['state']['results'], static fn (array $item): bool => in_array($item['code'], ['target_changed', 'snapshot_changed', 'local_changes', 'integrity_unknown'], true))) {
                return response()->json(['data' => new ThemeUpdateResource($result), 'message' => 'Theme update requires a fresh confirmation.', 'errors' => ['code' => ApiErrorCode::ThemeUpdateConflict->value, 'params' => []]], 409);
            }

            return $this->success(new ThemeUpdateResource($result));
        } catch (\RuntimeException $exception) {
            $conflict = str_contains($exception->getMessage(), 'operation is in progress');

            return response()->json(['data' => null, 'message' => 'Theme update operation failed.', 'errors' => ['code' => $conflict ? ApiErrorCode::ThemeUpdateConflict->value : ApiErrorCode::ThemeUpdateFailed->value, 'params' => []]], $conflict ? 409 : 503);
        }
    }
}
