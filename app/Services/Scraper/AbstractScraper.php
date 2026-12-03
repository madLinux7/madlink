<?php

declare(strict_types=1);

namespace App\Services\Scraper;

use App\Services\RestrictedHttpFetcher;
use Illuminate\Support\Facades\Log;
use Override;
use RuntimeException;

/**
 * Shared HTTP fetch logic with browser-like headers to bypass basic bot detection.
 *
 * Falls back to headless Chromium (via HeadlessFetcher) for blocked responses
 * and successful responses that a platform identifies as requiring rendering.
 * Subclasses implement parseHtml() for platform-specific DOM parsing.
 */
abstract class AbstractScraper implements ScraperInterface
{
    /**
     * Browser-like headers that bypass basic bot detection (User-Agent checks,
     * Sec-Fetch validation, Accept sniffing). These mirror a real Chrome 137
     * navigation request.
     *
     * @var array<string, string>
     */
    private const array BROWSER_HEADERS = [
        'User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/137.0.0.0 Safari/537.36',
        'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,image/apng,*/*;q=0.8',
        'Accept-Language' => 'en-US,en;q=0.9',
        'Accept-Encoding' => 'gzip, deflate, br',
        'Sec-Ch-Ua' => '"Chromium";v="137", "Not/A)Brand";v="24", "Google Chrome";v="137"',
        'Sec-Ch-Ua-Mobile' => '?0',
        'Sec-Ch-Ua-Platform' => '"Linux"',
        'Sec-Fetch-Dest' => 'document',
        'Sec-Fetch-Mode' => 'navigate',
        'Sec-Fetch-Site' => 'none',
        'Sec-Fetch-User' => '?1',
        'Upgrade-Insecure-Requests' => '1',
        'Cache-Control' => 'max-age=0',
    ];

    public function __construct(
        private readonly HeadlessFetcher $headlessFetcher,
        private readonly RestrictedHttpFetcher $remote,
    ) {}

    #[Override]
    public function scrape(string $url, bool $scrapeThumbnails = false): array
    {
        $html = $this->fetchHtml($url);

        return $this->parseHtml($html, $url, $scrapeThumbnails);
    }

    /**
     * Parse platform-specific HTML into normalized link data.
     *
     * @return array{
     *   profile: array{
     *     name: ?string,
     *     description: ?string,
     *     picture_url: ?string,
     *     seo_title: ?string,
     *     seo_description: ?string,
     *     social_links: array<int, array{platform: string, url: string}>
     *   },
     *   links: array<int, array{title: string, url: string, thumbnail_url: ?string}>
     * }
     */
    abstract protected function parseHtml(string $html, string $url, bool $scrapeThumbnails): array;

    protected function detectSocialPlatform(string $url): string
    {
        if (str_starts_with($url, 'mailto:')) {
            return 'email';
        }

        $host = parse_url($url, PHP_URL_HOST);
        if (! $host) {
            return 'website';
        }

        if (str_contains($host, 'tiktok.com')) {
            return 'tiktok';
        }
        if (str_contains($host, 'instagram.com')) {
            return 'instagram';
        }
        if (str_contains($host, 'snapchat.com')) {
            return 'snapchat';
        }
        if (str_contains($host, 'twitter.com') || str_contains($host, 'x.com')) {
            return 'twitter';
        }
        if (str_contains($host, 'youtube.com') || str_contains($host, 'youtu.be')) {
            return 'youtube';
        }
        if (str_contains($host, 'github.com')) {
            return 'github';
        }
        if (str_contains($host, 'linkedin.com') || str_contains($host, 'linked.in')) {
            return 'linkedin';
        }
        if (str_contains($host, 'twitch.tv')) {
            return 'twitch';
        }

        return 'website';
    }

    /**
     * Fetch HTML with browser-like headers.
     *
     * Strategy:
     * 1. Static HTTP with browser headers (fast, lightweight)
     * 2. On 403 or an incomplete platform response → headless Chromium via CDP
     */
    protected function fetchHtml(string $url): string
    {
        $response = $this->remote->get($url, RestrictedHttpFetcher::HTML_MAX_BYTES, self::BROWSER_HEADERS);

        if ($response->status() === 404) {
            throw new RuntimeException('The provided profile could not be found (404).');
        }

        // 403 → bot detection active, try headless Chromium
        if ($response->status() === 403) {
            return $this->fetchWithHeadless($url);
        }

        if (! $response->successful()) {
            throw new RuntimeException('Failed to fetch the profile. HTTP status: '.$response->status());
        }

        $html = $response->body();
        if ($this->requiresHeadlessRendering($html)) {
            return $this->fetchWithHeadless($url, 'Static response requires headless rendering');
        }

        return $html;
    }

    /**
     * Determine whether a successful static response still requires browser rendering.
     */
    protected function requiresHeadlessRendering(string $html): bool
    {
        return false;
    }

    /**
     * Fallback: fetch via headless Chromium when static HTTP is blocked.
     *
     * @throws RuntimeException When headless is disabled or unavailable
     */
    private function fetchWithHeadless(
        string $url,
        string $logMessage = 'Static HTTP blocked (403), falling back to headless Chromium',
    ): string {
        if (! config('scraper.enabled')) {
            throw new RuntimeException('The profile requires browser rendering. Link import is disabled.');
        }

        if (! $this->headlessFetcher->isAvailable()) {
            Log::warning('Headless Chromium not available for fallback scraping', ['url' => $url]);

            throw new RuntimeException(
                'The profile requires browser rendering. Install chromium-browser for headless fallback.',
            );
        }

        Log::info($logMessage, ['url' => $url]);

        return $this->headlessFetcher->fetch($url);
    }
}
