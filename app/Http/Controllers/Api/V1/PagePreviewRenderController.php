<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\PagePreviewRenderRequest;
use App\Models\Page;
use App\Services\PagePreviewRenderer;
use App\Theming\ThemeRegistry;
use Illuminate\Http\JsonResponse;
use Throwable;

final class PagePreviewRenderController extends Controller
{
    public function __construct(
        private readonly PagePreviewRenderer $renderer,
        private readonly ThemeRegistry $themes,
    ) {}

    public function store(PagePreviewRenderRequest $request, Page $page): JsonResponse
    {
        $validated = $request->validated();
        $effectiveTheme = $validated['page']['theme'] ?? $page->theme;

        if (($conflict = $this->renderer->revisionConflict($page, $validated)) !== null) {
            return response()->json($conflict, 409)->header('Cache-Control', 'no-store, private');
        }

        if (! $this->themes->isValid($effectiveTheme)) {
            return response()
                ->json([
                    'data' => ['revision' => $validated['revision']],
                    'message' => 'The selected theme is unavailable.',
                    'errors' => ['theme' => ['The selected theme is unavailable.']],
                ], 503)
                ->header('Cache-Control', 'no-store, private');
        }

        try {
            $html = $this->renderer->render($request, $page, $validated);
        } catch (Throwable $exception) {
            report($exception);

            return response()
                ->json([
                    'data' => ['revision' => $validated['revision']],
                    'message' => 'The selected theme could not be rendered.',
                    'errors' => ['theme' => ['The selected theme could not be rendered.']],
                ], 503)
                ->header('Cache-Control', 'no-store, private');
        }

        return response()->json([
            'data' => ['revision' => $validated['revision'], 'html' => $html],
            'message' => 'Success',
            'errors' => null,
        ])->header('Cache-Control', 'no-store, private');
    }
}
