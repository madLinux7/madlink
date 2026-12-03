<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\QuotaType;
use App\Http\Controllers\Controller;
use App\Http\Requests\PageSetupImportRequest;
use App\Http\Traits\ApiResponse;
use App\Models\Page;
use App\Models\User;
use App\Services\AccountQuotaService;
use App\Services\FaviconService;
use App\Services\ImageService;
use App\Services\PageResponseService;
use Illuminate\Http\JsonResponse;
use Throwable;

final class PageSetupController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly AccountQuotaService $quotas,
        private readonly ImageService $imageService,
        private readonly \App\Services\MediaCatalogService $catalog,
        private readonly FaviconService $faviconService,
        private readonly PageResponseService $pageResponseService,
    ) {}

    public function import(PageSetupImportRequest $request, Page $page): JsonResponse
    {
        $profile = $request->validated('profile', []);
        $linksData = $request->validated('links', []);
        $favicons = $request->boolean('import_links')
            ? $this->faviconService->fetchBatch(collect($linksData)->pluck('url')->all())
            : [];
        $picturePath = null;
        try {
            if ($request->boolean('import_links')) {
                $this->quotas->transaction($page->owner_user_id, fn (User $owner) => $this->quotas->assertGrowth(
                    $owner,
                    QuotaType::Links,
                    count($linksData) - $page->links()->count(),
                ));
            }
            $picturePath = $request->boolean('import_picture') && ! empty($profile['picture_url'])
                ? $this->imageService->storeProfileImageFromUrl($profile['picture_url'], $page->id)
                : null;

            $this->quotas->transaction($page->owner_user_id, function (User $owner) use (
                $request,
                $page,
                $profile,
                $linksData,
                $favicons,
                $picturePath,
            ): void {
                $page->refresh();
                if ($request->boolean('import_links')) {
                    $this->quotas->assertGrowth(
                        $owner,
                        QuotaType::Links,
                        count($request->validated('links', [])) - $page->links()->count(),
                    );
                }
                if ($request->boolean('import_name') && array_key_exists('name', $profile)) {
                    $page->update(['title' => $profile['name']]);
                }

                if ($request->boolean('import_description') && array_key_exists('description', $profile)) {
                    $page->update(['bio' => $profile['description']]);
                }

                if ($request->boolean('import_seo_title') && array_key_exists('seo_title', $profile)) {
                    $page->update(['seo_title' => $profile['seo_title']]);
                }

                if ($request->boolean('import_seo_description') && array_key_exists('seo_description', $profile)) {
                    $page->update(['seo_description' => $profile['seo_description']]);
                }

                if ($request->boolean('import_social_links') && array_key_exists('social_links', $profile)) {
                    $page->update(['social_links' => $profile['social_links']]);
                }

                if ($request->boolean('import_links')) {
                    $page->links()->delete();

                    $sortOrder = 0;
                    foreach ($linksData as $linkData) {
                        $url = $linkData['url'];
                        $page->links()->create([
                            'title' => $linkData['title'],
                            'url' => $url,
                            'sort_order' => $sortOrder++,
                            'favicon_path' => $favicons[$url] ?? null,
                            'is_visible' => true,
                        ]);
                    }
                }
                if ($picturePath) {
                    $page->update(['image_path' => $picturePath]);
                }
                if (
                    $request->boolean('import_name')
                    || $request->boolean('import_description')
                    || $request->boolean('import_seo_title')
                    || $request->boolean('import_seo_description')
                    || $request->boolean('import_social_links')
                    || $request->boolean('import_picture')
                ) {
                    $page->increment('profile_revision');
                }
                if ($request->boolean('import_links')) {
                    $page->increment('links_revision');
                }
            });
        } catch (Throwable $exception) {
            if ($picturePath) {
                $this->catalog->discardUnattached($picturePath);
            }
            if ($exception instanceof \App\Exceptions\QuotaExceededException) {
                throw $exception;
            }
            report($exception);

            return $this->error('The media import failed.', 422);
        }

        return $this->success($this->pageResponseService->resource($page, $request->user()));
    }
}
