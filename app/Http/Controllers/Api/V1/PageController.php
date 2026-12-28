<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\QuotaType;
use App\Http\Controllers\Controller;
use App\Http\Requests\BackgroundUploadRequest;
use App\Http\Requests\ImageUploadRequest;
use App\Http\Requests\PageStoreRequest;
use App\Http\Requests\PageSupportUpdateRequest;
use App\Http\Requests\PageThemeResetRequest;
use App\Http\Requests\PageUpdateRequest;
use App\Http\Resources\PageResource;
use App\Http\Traits\ApiResponse;
use App\Models\Page;
use App\Models\User;
use App\Services\AccountQuotaService;
use App\Services\ColorService;
use App\Services\ImageService;
use App\Services\PageResponseService;
use App\Services\PageThemeResetService;
use App\Services\TemporaryAssetService;
use App\Theming\DesignConfigDefaults;
use App\Theming\ThemeRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

final class PageController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly AccountQuotaService $quotas,
        private readonly ImageService $imageService,
        private readonly ColorService $colorService,
        private readonly PageThemeResetService $pageThemeResetService,
        private readonly PageResponseService $pageResponseService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        // Authorized accounts must see assigned faulty-theme pages so they can repair them;
        // ValidThemeScope is boot-wide, so drop it here for the dashboard list.
        $pages = $request->user()->visiblePages()->with('legals')->get();

        return $this->success(PageResource::collection($pages));
    }

    public function store(PageStoreRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $page = app(ThemeRegistry::class)->lockedAfterRescan(fn (): Page => $this->quotas->transaction($request
            ->user()
            ->accountOwnerId(), function (User $owner) use ($request, $validated): Page {
                $theme = app(ThemeRegistry::class)->requireAvailable($validated['theme'] ?? 'aviditas');
                $this->quotas->assertGrowth($owner, QuotaType::Pages, 1);

                $page = Page::create([
                    'owner_user_id' => $owner->id,
                    'slug' => $validated['slug'],
                    'title' => $validated['title'] ?? $validated['slug'],
                    'is_published' => false,
                    'theme' => $theme->slug,
                    'theme_config' => DesignConfigDefaults::standard($theme),
                ]);
                $request->user()->apiToken()?->addCreatedPage($page);

                return $page;
            }));

        return $this->created(new PageResource($page->fresh()));
    }

    public function show(Request $request, Page $page): JsonResponse
    {
        Gate::authorize('view', $page);

        // The page the dashboard opens next is the person's choice, not the one an API token read.
        if ($request->user()->apiToken() === null && $request->user()->last_visited_page_id !== $page->id) {
            $request->user()->update(['last_visited_page_id' => $page->id]);
        }

        return $this->success($this->pageResponseService->resource($page, $request->user(), true));
    }

    public function update(PageUpdateRequest $request, Page $page): JsonResponse
    {
        return app(ThemeRegistry::class)->lockedAfterRescan(function () use ($request, $page): JsonResponse {
            $validated = $request->validated();

            if (isset($validated['theme_config']) && \is_array($validated['theme_config'])) {
                $validated['theme_config'] = DesignConfigDefaults::merge(
                    $page->theme_config ?? [],
                    $validated['theme_config'],
                );
            }

            $domains = [
                'profile' => ['title', 'bio', 'social_links', 'seo_title', 'seo_description', 'is_published'],
                'design' => ['theme', 'theme_config', 'custom_css'],
                'support' => ['support_links'],
                'links' => ['forward_utms'],
            ];
            foreach ($domains as $domain => $fields) {
                if (array_intersect(array_keys($validated), $fields) === []) {
                    continue;
                }

                $page->{$domain.'_revision'}++;
            }
            if (array_intersect(array_keys($validated), ['theme', 'theme_config', 'custom_css']) !== []) {
                app(ThemeRegistry::class)->requireAvailable($validated['theme'] ?? $page->theme);
            }
            $page->fill($validated)->save();

            return $this->success($this->pageResponseService->resource($page, $request->user()));
        });
    }

    public function resetTheme(PageThemeResetRequest $request, Page $page): JsonResponse
    {
        $this->pageThemeResetService->reset($page, $request->validated('theme'));
        $page->increment('design_revision');

        return $this->success($this->pageResponseService->resource($page, $request->user()));
    }

    public function updateSupport(PageSupportUpdateRequest $request, Page $page): JsonResponse
    {
        $page->fill($request->validated());
        $page->support_revision++;
        $page->save();

        return $this->success($this->pageResponseService->resource($page, $request->user()));
    }

    public function destroy(Request $request, Page $page): JsonResponse
    {
        Gate::authorize('delete', $page);

        $page->delete();

        return $this->success(null, 'Page deleted.');
    }

    public function uploadImage(ImageUploadRequest $request, Page $page): JsonResponse
    {
        try {
            $path = $request->filled('source_key')
                ? app(TemporaryAssetService::class)->storeSource($page, $request->user(), 'profile-image', $request->validated('source_key'), $page->id)
                : $this->imageService->storeProfileImage($request->file('image'), $page->id);
            $page->update(['image_path' => $path]);

            $computedAccent = $this->colorService->computeAccentFromImage($path);

            $config = $page->theme_config ?? [];
            $config['computed_accent_color'] = $computedAccent;
            $page->update(['theme_config' => $config]);
            $page->increment('profile_revision');

            return $this->success($this->pageResponseService->resource($page, $request->user()));
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function deleteImage(Request $request, Page $page): JsonResponse
    {
        Gate::authorize('writeMedia', $page);

        $updateData = ['image_path' => null];
        $config = $page->theme_config ?? [];
        unset($config['computed_accent_color']);
        if (isset($config['background']) && $config['background'] === 'profile_pic') {
            $config['background'] = 'gradient';
        }
        $updateData['theme_config'] = $config;

        $page->update($updateData);
        $page->increment('profile_revision');

        return $this->success($this->pageResponseService->resource($page, $request->user()), 'Image removed.');
    }

    public function uploadBackground(BackgroundUploadRequest $request, Page $page): JsonResponse
    {
        try {
            $path = $request->filled('source_key')
                ? app(TemporaryAssetService::class)->storeSource($page, $request->user(), 'background', $request->validated('source_key'), $page->id)
                : $this->imageService->storeBackgroundImage($request->file('image'), $page->id);
            $page->update(['background_path' => $path]);

            $computedAccent = $this->colorService->computeAccentFromImage($path);
            $config = $page->theme_config ?? [];
            $config['computed_accent_color'] = $computedAccent;
            $page->update(['theme_config' => $config]);
            $page->increment('design_revision');

            return $this->success($this->pageResponseService->resource($page, $request->user()));
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function deleteBackground(Request $request, Page $page): JsonResponse
    {
        Gate::authorize('writeMedia', $page);

        $updateData = ['background_path' => null];
        $config = $page->theme_config ?? [];
        unset($config['computed_accent_color']);
        if (isset($config['background']) && $config['background'] === 'custom') {
            $config['background'] = 'gradient';
        }
        $updateData['theme_config'] = $config;

        $page->update($updateData);
        $page->increment('design_revision');

        return $this->success($this->pageResponseService->resource($page, $request->user()), 'Background removed.');
    }
}
