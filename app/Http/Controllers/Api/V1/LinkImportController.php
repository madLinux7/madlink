<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\QuotaExceededException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ImportLinksRequest;
use App\Http\Requests\ScrapeRequest;
use App\Http\Resources\LinkResource;
use App\Http\Traits\ApiResponse;
use App\Models\Page;
use App\Services\LinkImportService;
use App\Services\Scraper\HeadlessFetcher;
use App\Services\Scraper\ScraperFactory;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

final class LinkImportController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly ScraperFactory $scraperFactory,
        private readonly LinkImportService $imports,
        private readonly HeadlessFetcher $headlessFetcher,
    ) {}

    public function scrape(ScrapeRequest $request, Page $page): JsonResponse
    {
        // 404 rather than 5xx: a disabled scraper is deliberate configuration, not an outage.
        if (! $this->headlessFetcher->isAvailable()) {
            return $this->notFound('Link import is not available on this instance.');
        }

        try {
            $scraper = $this->scraperFactory->resolve($request->input('url'));
            $data = $scraper->scrape($request->input('url'), $request->boolean('scrape_thumbnails'));

            return $this->success($data);
        } catch (InvalidArgumentException|RuntimeException $exception) {
            report($exception);

            return $this->error('The profile could not be imported.', 422);
        }
    }

    public function import(ImportLinksRequest $request, Page $page): JsonResponse
    {
        try {
            return $this->success(LinkResource::collection($this->imports->import(
                $page,
                $request->user(),
                $request->validated('links'),
                $request->boolean('import_thumbnails'),
            )));
        } catch (QuotaExceededException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);

            return $this->error('The media import failed.', 422);
        }
    }
}
