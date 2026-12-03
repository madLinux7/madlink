<?php

declare(strict_types=1);

namespace App\Services\Scraper;

interface ScraperInterface
{
    /**
     * Scrape a link-in-bio page and return profile data + links.
     *
     * @return array{
     *   profile: array{
     *     name: ?string,
     *     description: ?string,
     *     picture_url: ?string,
     *     social_links: array<int, array{platform: string, url: string}>
     *   },
     *   links: array<int, array{title: string, url: string, thumbnail_url: ?string}>
     * }
     */
    public function scrape(string $url, bool $scrapeThumbnails = false): array;
}
