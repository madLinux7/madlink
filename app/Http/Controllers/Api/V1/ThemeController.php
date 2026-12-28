<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ThemeInstallRequest;
use App\Http\Requests\ThemeMarketplaceRequest;
use App\Http\Requests\ThemePresentationRequest;
use App\Http\Resources\ThemeDiagnosticResource;
use App\Http\Resources\ThemeMarketplaceResource;
use App\Http\Resources\ThemeResource;
use App\Http\Traits\ApiResponse;
use App\Services\ThemeMarketplaceService;
use App\Services\ThemeService;
use App\Theming\Catalog\ThemeCatalog;
use App\Theming\Distribution\ThemeInstaller;
use App\Theming\ThemeRegistry;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class ThemeController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly ThemeService $themeService,
        private readonly ThemeRegistry $themeRegistry,
    ) {}

    public function themes(): JsonResponse
    {
        return $this->themeRegistry->locked(function (): JsonResponse {
            return $this->success(ThemeResource::collection(array_values($this->themeRegistry->all())));
        });
    }

    public function catalog(ThemeCatalog $catalog): JsonResponse
    {
        return $this->success($catalog->read());
    }

    public function refreshCatalog(Request $request, ThemeCatalog $catalog): JsonResponse
    {
        abort_unless($request->user()?->canInstallThemes(), 403);
        try {
            return $this->success($catalog->refresh());
        } catch (RuntimeException $exception) {
            return $this->error('Theme catalog refresh failed. The last successful catalog is retained.', 503);
        }
    }

    public function marketplace(ThemeMarketplaceRequest $request, ThemeMarketplaceService $marketplace): JsonResponse
    {
        return $this->success(new ThemeMarketplaceResource($marketplace->listing(
            $request->user(),
            $request->validated(),
        )));
    }

    public function marketplaceDetail(
        Request $request,
        string $slug,
        ThemeMarketplaceService $marketplace,
    ): JsonResponse {
        return $this->success(new ThemeMarketplaceResource($marketplace->detail($request->user(), $slug)));
    }

    public function presentation(
        ThemePresentationRequest $request,
        string $slug,
        ThemeMarketplaceService $marketplace,
    ): JsonResponse {
        return $this->success(new ThemeMarketplaceResource($marketplace->presentation($slug, $request->validated())));
    }

    public function install(
        ThemeInstallRequest $request,
        ThemeInstaller $installer,
        ThemeMarketplaceService $marketplace,
    ): JsonResponse {
        $data = $request->validated();
        try {
            $installer->install(
                $data['slug'],
                (int) $data['theme_version'],
                $data['catalog_revision'],
                $request->user(),
            );

            return $this->created(new ThemeMarketplaceResource($marketplace->detail($request->user(), $data['slug'])));
        } catch (QueryException|HttpExceptionInterface $exception) {
            throw $exception;
        } catch (RuntimeException $exception) {
            return $this->error($exception->getMessage(), 409);
        }
    }

    public function usage(Request $request, string $slug, ThemeMarketplaceService $marketplace): JsonResponse
    {
        return $this->success($marketplace->usage($request->user(), $slug));
    }

    public function uninstall(Request $request, string $slug, ThemeMarketplaceService $marketplace): JsonResponse
    {
        abort_unless($request->user()?->canUninstallThemes(), 403);
        try {
            $marketplace->uninstall($slug, $request->user());

            return $this->success(null, 'Theme uninstalled.');
        } catch (QueryException|HttpExceptionInterface $exception) {
            throw $exception;
        } catch (RuntimeException $exception) {
            return $this->error($exception->getMessage(), 409);
        }
    }

    public function gradients(): JsonResponse
    {
        return $this->success($this->themeService->listGradients());
    }

    public function diagnostics(Request $request): JsonResponse
    {
        abort_unless($request->user()?->administersInstance(), 403);

        return $this->success(ThemeDiagnosticResource::collection(array_values($this->themeRegistry->withFaulty())));
    }
}
