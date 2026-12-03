<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\PageViewEuAttributionRequest;
use App\Models\Page;
use App\Services\PageViewEuAttributionService;
use Illuminate\Http\Response;

final class PageViewEuAttributionController extends Controller
{
    public function __invoke(PageViewEuAttributionRequest $request, Page $page, PageViewEuAttributionService $service): Response
    {
        abort_unless($page->is_published, 404);
        $payload = $request->validated();
        $service->attribute($page, $payload['token'], $payload);

        return response()->noContent();
    }
}
