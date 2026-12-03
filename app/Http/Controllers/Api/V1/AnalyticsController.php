<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\AnalyticsRequest;
use App\Http\Traits\ApiResponse;
use App\Models\Page;
use App\Services\AnalyticsService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;

final class AnalyticsController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly AnalyticsService $analyticsService,
    ) {}

    public function overview(AnalyticsRequest $request, Page $page): JsonResponse
    {
        [$from, $to] = $this->resolveParams($request);

        return $this->success(
            $this->analyticsService->getOverview($page, $from, $to),
        );
    }

    public function clicks(AnalyticsRequest $request, Page $page): JsonResponse
    {
        [$from, $to] = $this->resolveParams($request);

        return $this->success(
            $this->analyticsService->getClicksByLink($page, $from, $to),
        );
    }

    public function referrers(AnalyticsRequest $request, Page $page): JsonResponse
    {
        [$from, $to] = $this->resolveParams($request);

        return $this->success(
            $this->analyticsService->getTopReferrers($page, $from, $to),
        );
    }

    public function countries(AnalyticsRequest $request, Page $page): JsonResponse
    {
        [$from, $to] = $this->resolveParams($request);

        return $this->success(
            $this->analyticsService->getCountryBreakdown($page, $from, $to),
        );
    }

    public function utms(AnalyticsRequest $request, Page $page): JsonResponse
    {
        [$from, $to] = $this->resolveParams($request);

        return $this->success(
            $this->analyticsService->getTopUtms($page, $from, $to),
        );
    }

    /**
     * Resolve the date range from request.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private function resolveParams(AnalyticsRequest $request): array
    {
        $from = Carbon::parse(
            $request->query('from', now()->subDays(30)->toDateString()),
        )->startOfDay();

        $to = Carbon::parse(
            $request->query('to', now()->toDateString()),
        )->endOfDay();

        return [$from, $to];
    }
}
