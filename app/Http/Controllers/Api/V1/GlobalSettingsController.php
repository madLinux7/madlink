<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\GlobalSettingsRequest;
use App\Http\Traits\ApiResponse;
use App\Services\GlobalSettingsService;
use Illuminate\Http\JsonResponse;

final class GlobalSettingsController extends Controller
{
    use ApiResponse;

    public function show(GlobalSettingsRequest $request, GlobalSettingsService $settings): JsonResponse
    {
        return $this->success($settings->snapshot());
    }

    public function update(GlobalSettingsRequest $request, GlobalSettingsService $settings): JsonResponse
    {
        return $this->success($settings->update($request->validated()), 'Global settings saved.');
    }

    public function legalManagementImpact(GlobalSettingsRequest $request): JsonResponse
    {
        $pages = \App\Models\Page::withoutGlobalScopes()->whereHas('legals', fn ($query) => $query->where('type', 'privacy_policy')->where(fn ($query) => $query->whereNull('external_url')->orWhere('external_url', '')))
            ->orderBy('id')->get(['id', 'title', 'slug'])->map(fn ($page): array => ['id' => $page->id, 'name' => $page->title, 'slug' => $page->slug]);

        return $this->success(['pages' => $pages]);
    }

    public function features(GlobalSettingsService $settings): JsonResponse
    {
        return $this->success($settings->snapshot()['effective']);
    }
}
