<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\LegalType;
use App\Http\Controllers\Controller;
use App\Http\Requests\InstanceLegalAssignRequest;
use App\Http\Resources\LegalResource;
use App\Http\Traits\ApiResponse;
use App\Models\Legal;
use App\Services\InstanceLegalService;
use Illuminate\Http\JsonResponse;

final class InstanceLegalController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly InstanceLegalService $instanceLegals,
    ) {}

    /** Public: only whether each instance text exists and where it is published. */
    public function index(): JsonResponse
    {
        return $this->success($this->instanceLegals->publicUrls());
    }

    /** Answers every text of the type, so a client can update their flags and permissions in place. */
    public function update(InstanceLegalAssignRequest $request, string $type): JsonResponse
    {
        $legalType = LegalType::from($type);
        $this->instanceLegals->assign($legalType, $request->validated('legal_id'));

        return $this->success(LegalResource::collection(Legal::query()->ofType($legalType)->latest()->get()), 'Instance-wide legal assignment updated.');
    }
}
