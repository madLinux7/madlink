<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\AboutAndLicenseRequest;
use App\Http\Resources\AboutAndLicenseResource;
use App\Http\Traits\ApiResponse;
use App\Services\AboutAndLicenseService;
use Illuminate\Http\JsonResponse;

final class AboutAndLicenseController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly AboutAndLicenseService $service,
    ) {}

    public function __invoke(AboutAndLicenseRequest $request): JsonResponse
    {
        return $this->success(new AboutAndLicenseResource($this->service->information($request->validated(
            'lang',
            'en',
        ))));
    }
}
