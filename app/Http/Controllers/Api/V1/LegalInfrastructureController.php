<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\LegalInfrastructureWriteRequest;
use App\Http\Resources\LegalInfrastructureResource;
use App\Http\Traits\ApiResponse;
use App\Models\LegalInfrastructure;
use App\Services\LegalInfrastructureService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class LegalInfrastructureController extends Controller
{
    use ApiResponse;

    public function __construct(private LegalInfrastructureService $service) {}

    public function show(): JsonResponse
    {
        Gate::authorize('update', LegalInfrastructure::class);

        return $this->success(new LegalInfrastructureResource($this->service->snapshot()));
    }

    public function update(LegalInfrastructureWriteRequest $request): JsonResponse
    {
        return $this->success(new LegalInfrastructureResource($this->service->write($request->validated())));
    }
}
